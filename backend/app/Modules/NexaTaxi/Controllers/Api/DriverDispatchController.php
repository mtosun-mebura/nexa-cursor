<?php

namespace App\Modules\NexaTaxi\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\NexaTaxi\Http\Resources\TaxiDispatchOfferResource;
use App\Modules\NexaTaxi\Models\DriverAvailability;
use App\Modules\NexaTaxi\Models\RideDispatchOffer;
use App\Modules\NexaTaxi\Models\RidePayment;
use App\Modules\NexaTaxi\Models\RideRequest;
use App\Modules\NexaTaxi\Services\DriverCompletedRideArchiveService;
use App\Modules\NexaTaxi\Services\MarketplacePickupConfirmationService;
use App\Modules\NexaTaxi\Services\RideChatService;
use App\Modules\NexaTaxi\Services\RideClaimService;
use App\Modules\NexaTaxi\Services\RideDispatchService;
use App\Modules\NexaTaxi\Services\TaxiDispatchSettingsService;
use App\Modules\NexaTaxi\Services\TaxiNetworkPartnershipService;
use App\Modules\NexaTaxi\Services\TaxiPickupProposalService;
use App\Modules\NexaTaxi\Services\TaxiRideAuction;
use App\Modules\NexaTaxi\Services\TaxiRideCancellationService;
use App\Modules\NexaTaxi\Services\TaxiRidePaymentService;
use App\Modules\NexaTaxi\Support\TaxiDispatchSchema;
use App\Services\ModuleDatabaseService;
use App\Services\Payout\DriverRidePayoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

class DriverDispatchController extends Controller
{
    public function inbox(
        Request $request,
        ModuleDatabaseService $moduleDb,
        RideDispatchService $dispatch
    ): JsonResponse {
        $user = $request->user();
        $conn = $moduleDb->getModuleConnectionName('taxi');
        TaxiDispatchSchema::ensureOfferArchiveColumn($conn);
        TaxiDispatchSchema::ensurePickupProposalColumns($conn);

        $companyId = (int) $request->attributes->get('taxi_company_id');

        // Vóór sync: een veilingstap verlengt hetzelfde aanbod, zonder nieuwe push.
        $dispatch->keepOpenAuctionOffersVisible($conn, (int) $user->id);

        $maintainKey = 'taxi_inbox_maintain:'.$companyId.':'.$user->id;
        if (Cache::add($maintainKey, 1, 12)) {
            $dispatch->expireStaleOffers($conn);
            if (TaxiDispatchSchema::tablesExist($conn)) {
                $dispatch->expireOffersForPastPickups($conn, $companyId);
            }
        }
        // Elke inbox-pull vult een gemist aanbod aan. De 12s-cache gold ook hiervoor,
        // waardoor een rit die net geboekt was pas na de volgende cache-ronde verscheen
        // — of helemaal niet als de app daarna op standby ging.
        if (TaxiDispatchSchema::tablesExist($conn)) {
            $dispatch->syncPendingOffersForDriver($conn, $companyId, (int) $user->id);
        }

        if (TaxiDispatchSchema::driverAvailabilityExists($conn)) {
            DriverAvailability::on($conn)->updateOrCreate(
                ['driver_id' => $user->id],
                ['company_id' => $companyId, 'last_seen_at' => now()]
            );
        }

        $dispatchSettings = app(TaxiDispatchSettingsService::class);
        $pickupCutoff = $dispatchSettings->pickupQueueCutoffAt($companyId);
        $vehicleId = $this->resolveDriverVehicleId($request, $conn, (int) $user->id);
        $networkMeta = $this->networkMetaForCompany($companyId);

        $offers = RideDispatchOffer::on($conn)
            ->with('rideRequest')
            ->inboxForDriver($user->id, $pickupCutoff)
            ->get()
            ->sortBy(function (RideDispatchOffer $offer) {
                $pickupAt = $offer->rideRequest?->pickup_at;

                return $pickupAt ? $pickupAt->timestamp : PHP_INT_MAX;
            })
            ->values();

        $overdueReleasedOffers = RideDispatchOffer::on($conn)
            ->with('rideRequest')
            ->overdueReleasedForDriver($user->id, $pickupCutoff)
            ->get()
            ->sortByDesc(function (RideDispatchOffer $offer) {
                return $offer->responded_at?->timestamp ?? $offer->offered_at?->timestamp ?? 0;
            })
            ->values();

        $overdueReleasedOfferIds = $overdueReleasedOffers->pluck('id');

        $archivedOffers = RideDispatchOffer::on($conn)
            ->with('rideRequest')
            ->archivedForDriver($user->id)
            ->orderByDesc('archived_at')
            ->limit(50)
            ->get();

        $declinedOffers = RideDispatchOffer::on($conn)
            ->with('rideRequest')
            ->declinedForDriver($user->id, $pickupCutoff)
            ->whereNotIn('id', $overdueReleasedOfferIds)
            ->get()
            ->sortByDesc(function (RideDispatchOffer $offer) {
                return $offer->responded_at?->timestamp ?? 0;
            })
            ->values();

        $recentlyCancelledMinutes = max(
            1,
            min(60, (int) config('taxi-dispatch.recently_cancelled_offer_minutes', 5))
        );
        $cancelledOffers = RideDispatchOffer::on($conn)
            ->with('rideRequest')
            ->recentlyCancelledForDriver((int) $user->id, $recentlyCancelledMinutes)
            ->get()
            ->sortByDesc(function (RideDispatchOffer $offer) {
                return $offer->responded_at?->timestamp ?? 0;
            })
            ->values();

        $unclaimedRides = Cache::remember(
            'taxi_unclaimed:'.$companyId,
            20,
            fn () => $dispatch->unclaimedRidesForCompany($conn, $companyId)
        );

        $assignedRides = RideRequest::on($conn)
            ->visibleToDriver((int) $user->id, $vehicleId)
            ->where('status', RideRequest::STATUS_ASSIGNED)
            ->orderBy('pickup_at')
            ->get();

        $activeRide = $assignedRides->first(
            fn (RideRequest $ride) => $ride->blocksDriverFromOtherRides()
        ) ?? $assignedRides->first();

        $parkedAssignedRides = $assignedRides
            ->filter(fn (RideRequest $ride) => $activeRide && (int) $ride->id !== (int) $activeRide->id)
            ->values();

        if ($activeRide && $activeRide->payment_status !== RideRequest::PAYMENT_STATUS_PAID) {
            $openPayment = RidePayment::on($conn)
                ->where('ride_request_id', $activeRide->id)
                ->whereIn('channel', [RidePayment::CHANNEL_DRIVER, RidePayment::CHANNEL_BOOKING])
                ->where('status', RidePayment::STATUS_OPEN)
                ->orderByDesc('id')
                ->first();

            if ($openPayment) {
                app(TaxiRidePaymentService::class)->syncRidePaymentFromMollie($conn, $openPayment);
                $activeRide = $activeRide->fresh();
            }
        }

        $pendingApprovalOffers = RideDispatchOffer::on($conn)
            ->with('rideRequest')
            ->awaitingCustomerApprovalForDriver((int) $user->id)
            ->get()
            ->sortByDesc(function (RideDispatchOffer $offer) {
                return $offer->rideRequest?->pickup_proposal_sent_at?->timestamp
                    ?? $offer->responded_at?->timestamp
                    ?? 0;
            })
            ->values();

        $customerDeclinedProposalOffers = RideDispatchOffer::on($conn)
            ->with('rideRequest')
            ->customerDeclinedProposalForDriver((int) $user->id)
            ->get()
            ->sortByDesc(function (RideDispatchOffer $offer) {
                return $offer->rideRequest?->pickup_proposal_responded_at?->timestamp
                    ?? $offer->responded_at?->timestamp
                    ?? 0;
            })
            ->values();

        $openProposalRideIds = $pendingApprovalOffers
            ->concat($customerDeclinedProposalOffers)
            ->map(fn (RideDispatchOffer $offer) => (int) $offer->ride_request_id)
            ->unique()
            ->all();

        $acceptedRides = RideRequest::on($conn)
            ->visibleToDriver((int) $user->id, $vehicleId)
            ->where('status', RideRequest::STATUS_ACCEPTED)
            ->orderBy('pickup_at')
            ->get()
            ->reject(fn (RideRequest $ride) => in_array((int) $ride->id, $openProposalRideIds, true))
            ->values();

        $scheduledRides = $acceptedRides
            ->filter(fn (RideRequest $ride) => ! $dispatchSettings->scheduledRideIsOverdue($ride, $companyId))
            ->values();

        $overdueAll = $acceptedRides
            ->filter(fn (RideRequest $ride) => $dispatchSettings->scheduledRideIsOverdue($ride, $companyId))
            ->sortByDesc(fn (RideRequest $ride) => $ride->pickup_at?->getTimestamp() ?? 0)
            ->values();

        // Een open marktplaatsrit blijft bij de chauffeur staan. Auto-archiveren
        // stopte die rit in een lijst die de app niet tekent, terwijl de klant
        // hem nog als geboekte rit ziet.
        $archivedOverdueScheduledRides = $overdueAll
            ->filter(fn (RideRequest $ride) => $dispatchSettings->scheduledRideIsAutoArchived($ride, $companyId)
                && ! $ride->isNexaSuiteBooking()
                && ! $ride->isCustomerAppMarketplaceBooking())
            ->values();

        $archivedIds = $archivedOverdueScheduledRides->pluck('id')->all();
        $overdueScheduledRides = $overdueAll
            ->reject(fn (RideRequest $ride) => in_array((int) $ride->id, $archivedIds, true))
            ->values();

        $completedAll = RideRequest::on($conn)
            ->visibleToDriver((int) $user->id, $vehicleId)
            ->where('status', RideRequest::STATUS_COMPLETED)
            ->where(function ($q) {
                $q->where('updated_at', '>=', now()->subDays(14))
                    ->orWhere('pickup_at', '>=', now()->subDays(14));
            })
            ->orderByDesc('updated_at')
            ->limit(80)
            ->get();

        $completedArchive = app(DriverCompletedRideArchiveService::class);
        $driverId = (int) $user->id;
        $completedVisible = $completedAll
            ->reject(fn (RideRequest $ride) => $completedArchive->isArchived($ride, $driverId)
                || $completedArchive->isDeleted($ride, $driverId))
            ->take(40)
            ->values();
        $archivedCompletedRides = $completedAll
            ->filter(fn (RideRequest $ride) => $completedArchive->isArchived($ride, $driverId)
                && ! $completedArchive->isDeleted($ride, $driverId))
            ->take(40)
            ->values();

        $payoutNotices = [];
        try {
            $payoutNotices = app(DriverRidePayoutService::class)->noticesForDriver((int) $user->id);
        } catch (\Throwable) {
            $payoutNotices = [];
        }

        $absenceAlert = Cache::pull('taxi_driver_absence_alert:'.(int) $user->id);
        $pickupProposalAlert = Cache::pull('taxi_driver_pickup_proposal_alert:'.(int) $user->id);
        $pickupDeniedAlert = Cache::get(MarketplacePickupConfirmationService::DRIVER_DENIED_ALERT_PREFIX.(int) $user->id);

        $waitingRideIds = $offers
            ->concat($pendingApprovalOffers)
            ->concat($declinedOffers)
            ->concat($customerDeclinedProposalOffers)
            ->concat($overdueReleasedOffers)
            ->concat($archivedOffers)
            ->concat($cancelledOffers)
            ->map(fn (RideDispatchOffer $offer) => $offer->rideRequest)
            ->filter(fn ($ride) => $ride && ! $ride->driver_id)
            ->map(fn (RideRequest $ride) => (int) $ride->id)
            ->unique()
            ->values()
            ->all();

        TaxiDispatchOfferResource::preloadWaitingState($conn, $waitingRideIds);
        try {
            return response()->json([
                'data' => [
                    'offers' => $offers->map(
                        fn (RideDispatchOffer $o) => TaxiDispatchOfferResource::fromOffer($o, $o->rideRequest)
                    )->values(),
                    'pending_approval_offers' => $pendingApprovalOffers->map(
                        fn (RideDispatchOffer $o) => TaxiDispatchOfferResource::fromOffer($o, $o->rideRequest, true)
                    )->values(),
                    'declined_offers' => $declinedOffers
                        ->concat($customerDeclinedProposalOffers)
                        ->map(fn (RideDispatchOffer $o) => TaxiDispatchOfferResource::fromOffer($o, $o->rideRequest))
                        ->values(),
                    'cancelled_offers' => $cancelledOffers
                        ->map(function (RideDispatchOffer $o) {
                            $data = TaxiDispatchOfferResource::fromOffer($o, $o->rideRequest);
                            $data['closed_at'] = $o->responded_at?->toIso8601String();
                            $data['ui_cancelled'] = true;

                            return $data;
                        })
                        ->values(),
                    'active_ride' => $activeRide
                        ? TaxiDispatchOfferResource::rideSummary($activeRide)
                        : null,
                    'parked_assigned_rides' => $parkedAssignedRides
                        ->map(fn (RideRequest $ride) => TaxiDispatchOfferResource::rideSummary($ride))
                        ->values(),
                    'scheduled_rides' => $scheduledRides
                        ->map(fn (RideRequest $ride) => TaxiDispatchOfferResource::rideSummary($ride, false, false))
                        ->values(),
                    'overdue_scheduled_rides' => $overdueScheduledRides
                        ->map(fn (RideRequest $ride) => TaxiDispatchOfferResource::rideSummary($ride, true, false))
                        ->values(),
                    'archived_overdue_scheduled_rides' => $archivedOverdueScheduledRides
                        ->map(fn (RideRequest $ride) => TaxiDispatchOfferResource::rideSummary($ride, true, false))
                        ->values(),
                    'completed_rides' => $completedVisible
                        ->map(fn (RideRequest $ride) => TaxiDispatchOfferResource::rideSummary($ride, false, false))
                        ->values(),
                    'archived_completed_rides' => $archivedCompletedRides
                        ->map(fn (RideRequest $ride) => TaxiDispatchOfferResource::rideSummary($ride, false, false))
                        ->values(),
                    'overdue_released_offers' => $overdueReleasedOffers
                        ->map(fn (RideDispatchOffer $offer) => TaxiDispatchOfferResource::fromOffer($offer, $offer->rideRequest, true))
                        ->values(),
                    'archived_offers' => $archivedOffers
                        ->map(fn (RideDispatchOffer $offer) => TaxiDispatchOfferResource::fromOffer($offer, $offer->rideRequest, true))
                        ->values(),
                    'payout_notices' => $payoutNotices,
                    'absence_alert' => is_array($absenceAlert) ? $absenceAlert : null,
                    'pickup_proposal_alert' => is_array($pickupProposalAlert) ? $pickupProposalAlert : null,
                    'pickup_denied_alert' => is_array($pickupDeniedAlert) ? $pickupDeniedAlert : null,
                ],
                'meta' => array_merge(
                    [
                        'server_time' => now()->toIso8601String(),
                        'poll_interval_ms' => (int) config('taxi-dispatch.inbox_poll_interval_ms', 3000),
                        'offer_ttl_seconds' => $dispatchSettings->offerTtlSeconds($companyId),
                        'past_pickup_grace_minutes' => $dispatchSettings->pastPickupGraceMinutes($companyId),
                        'past_pickup_grace_hours' => $dispatchSettings->pastPickupGraceHours($companyId),
                        'overdue_auto_archive_days' => $dispatchSettings->overdueAutoArchiveDays($companyId),
                        'require_en_route_before_start' => $dispatchSettings->requireEnRouteBeforeStart($companyId),
                        'unclaimed_rides' => $unclaimedRides,
                        'network' => $networkMeta,
                        'requires_vehicle_to_accept' => true,
                        'driver_cancel_reasons' => TaxiRideCancellationService::driverCancelReasons(),
                    ],
                    $dispatchSettings->paymentOptionsForTenant($companyId)
                ),
            ]);
        } finally {
            TaxiDispatchOfferResource::clearWaitingStatePreload();
        }
    }

    public function accept(
        Request $request,
        int $offer,
        ModuleDatabaseService $moduleDb,
        RideClaimService $claim
    ): JsonResponse {
        $conn = $moduleDb->getModuleConnectionName('taxi');
        $data = $request->validate([
            'pickup_at' => ['nullable', 'date'],
            'vehicle_id' => ['nullable', 'integer', 'min:1'],
        ]);

        try {
            $result = $claim->acceptOffer(
                $conn,
                $request->user(),
                $offer,
                $data['pickup_at'] ?? null,
                isset($data['vehicle_id']) ? (int) $data['vehicle_id'] : $this->resolveDriverVehicleId($request, $conn, (int) $request->user()->id)
            );
        } catch (ValidationException $e) {
            return response()->json([
                'message' => collect($e->errors())->flatten()->first() ?: 'Kan rit niet accepteren.',
                'errors' => $e->errors(),
            ], 409);
        }

        if (! empty($result['ride'])) {
            $result['ride'] = app(TaxiRideAuction::class)->lockAcceptedAmount($conn, $result['ride']);
        }

        $proposed = ! empty($result['pickup_proposed']);
        $viaApp = $proposed && ($result['ride']->isNexaSuiteBooking() ?? false);
        $message = $proposed
            ? ($viaApp
                ? 'Rit geaccepteerd. Nieuw ophaalmoment voorgesteld aan de klant in de app.'
                : 'Rit geaccepteerd. Nieuw ophaalmoment voorgesteld aan de klant via WhatsApp.')
            : 'Rit geaccepteerd.';

        return response()->json([
            'message' => $message,
            'data' => [
                'ride' => TaxiDispatchOfferResource::rideSummary($result['ride']),
                'offer_id' => $result['offer']->id,
                'pickup_proposed' => ! empty($result['pickup_proposed']),
            ],
        ]);
    }

    public function enRoute(
        Request $request,
        int $ride,
        ModuleDatabaseService $moduleDb,
        RideClaimService $claim
    ): JsonResponse {
        $conn = $moduleDb->getModuleConnectionName('taxi');

        try {
            $updated = $claim->markEnRouteToPickup($conn, $request->user(), $ride);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => collect($e->errors())->flatten()->first() ?: 'Kan status niet bijwerken.',
                'errors' => $e->errors(),
            ], 409);
        }

        return response()->json([
            'message' => 'Klant is geïnformeerd: chauffeur onderweg.',
            'data' => [
                'ride' => TaxiDispatchOfferResource::rideSummary($updated),
            ],
        ]);
    }

    public function start(
        Request $request,
        int $ride,
        ModuleDatabaseService $moduleDb,
        RideClaimService $claim
    ): JsonResponse {
        $conn = $moduleDb->getModuleConnectionName('taxi');

        $existing = RideRequest::on($conn)->find($ride);
        $driver = $request->user();
        $vehicleId = DriverAvailability::vehicleIdForDriver($conn, (int) $driver->id);
        $pickup = app(MarketplacePickupConfirmationService::class);
        $dispatchSettings = app(TaxiDispatchSettingsService::class);
        $driverCompanyId = (int) ($driver->company_id ?? 0) ?: null;

        if ($existing) {
            try {
                $dispatchSettings->assertCanStartAcceptedRide($existing, $driverCompanyId);
            } catch (ValidationException $e) {
                return response()->json([
                    'message' => collect($e->errors())->flatten()->first() ?: 'Tik eerst op Ophalen.',
                    'errors' => $e->errors(),
                ], 422);
            }
        }

        // Marktplaats: ophaal-PIN verplicht (Uber-achtig) vóór actieve rit.
        if (
            $existing
            && $existing->isVisibleToDriver((int) $driver->id, $vehicleId)
            && $pickup->appliesTo($existing)
            && $existing->status === RideRequest::STATUS_ACCEPTED
        ) {
            $validated = $request->validate([
                'pin' => ['required', 'string', 'regex:/^\d{4}$/'],
            ]);

            try {
                $started = $pickup->startWithPin($conn, $existing, $driver, $validated['pin']);
            } catch (ValidationException $e) {
                return response()->json([
                    'message' => collect($e->errors())->flatten()->first() ?: 'Kan rit niet starten.',
                    'errors' => $e->errors(),
                ], 422);
            }

            return response()->json([
                'message' => 'Rit gestart.',
                'pickup_warning' => $started['warning'],
                'data' => [
                    'ride' => TaxiDispatchOfferResource::rideSummary($started['ride']),
                ],
            ]);
        }

        try {
            $started = $claim->startRide($conn, $driver, $ride);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => collect($e->errors())->flatten()->first() ?: 'Kan rit niet starten.',
                'errors' => $e->errors(),
            ], 409);
        }

        return response()->json([
            'message' => 'Rit gestart.',
            'data' => [
                'ride' => TaxiDispatchOfferResource::rideSummary($started),
            ],
        ]);
    }

    public function release(
        Request $request,
        int $ride,
        ModuleDatabaseService $moduleDb,
        RideClaimService $claim
    ): JsonResponse {
        $conn = $moduleDb->getModuleConnectionName('taxi');

        try {
            $claim->releaseAcceptedRide($conn, $request->user(), $ride);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => collect($e->errors())->flatten()->first() ?: 'Kan rit niet vrijgeven.',
                'errors' => $e->errors(),
            ], 409);
        }

        return response()->json([
            'message' => 'Rit vrijgegeven. Andere chauffeurs kunnen deze nu overnemen.',
        ]);
    }

    public function cancel(
        Request $request,
        int $ride,
        ModuleDatabaseService $moduleDb,
        TaxiRideCancellationService $cancellation
    ): JsonResponse {
        $conn = $moduleDb->getModuleConnectionName('taxi');
        $allowed = array_column(TaxiRideCancellationService::driverCancelReasons(), 'code');
        $validated = $request->validate([
            'reason_code' => ['required', 'string', 'in:'.implode(',', $allowed)],
        ]);

        try {
            $result = $cancellation->cancelAcceptedByDriver(
                $conn,
                $request->user(),
                $ride,
                (string) $validated['reason_code']
            );
        } catch (ValidationException $e) {
            return response()->json([
                'message' => collect($e->errors())->flatten()->first() ?: 'Kan rit niet annuleren.',
                'errors' => $e->errors(),
            ], 409);
        }

        return response()->json([
            'message' => 'Rit geannuleerd. De klant ziet de gekozen reden.',
            'data' => [
                'ride' => TaxiDispatchOfferResource::rideSummary($result['ride']),
                'cancellation_message' => $result['message'],
                'refunded' => $result['refunded'],
            ],
        ]);
    }

    public function handOverToNetwork(
        Request $request,
        int $ride,
        ModuleDatabaseService $moduleDb,
        RideClaimService $claim
    ): JsonResponse {
        $conn = $moduleDb->getModuleConnectionName('taxi');
        $companyId = (int) $request->attributes->get('taxi_company_id');
        $data = $request->validate([
            'partner_company_ids' => ['nullable', 'array', 'max:50'],
            'partner_company_ids.*' => ['integer', 'min:1'],
        ]);

        try {
            $claim->handOverToNetwork(
                $conn,
                $request->user(),
                $ride,
                $companyId,
                $data['partner_company_ids'] ?? null
            );
        } catch (ValidationException $e) {
            return response()->json([
                'message' => collect($e->errors())->flatten()->first() ?: 'Kan rit niet overhandigen.',
                'errors' => $e->errors(),
            ], 409);
        }

        return response()->json([
            'message' => 'Rit overhandigd aan NEXA Network. Partner-chauffeurs krijgen het aanbod.',
            'data' => [
                'network' => $this->networkMetaForCompany($companyId),
            ],
        ]);
    }

    public function releaseReturn(
        Request $request,
        int $ride,
        ModuleDatabaseService $moduleDb,
        RideClaimService $claim
    ): JsonResponse {
        $conn = $moduleDb->getModuleConnectionName('taxi');

        try {
            $claim->releaseReturnLeg($conn, $request->user(), $ride);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => collect($e->errors())->flatten()->first() ?: 'Kan retourrit niet vrijgeven.',
                'errors' => $e->errors(),
            ], 409);
        }

        return response()->json([
            'message' => 'Retourrit vrijgegeven. Andere chauffeurs kunnen de terugweg overnemen.',
        ]);
    }

    public function startReturn(
        Request $request,
        int $ride,
        ModuleDatabaseService $moduleDb,
        RideClaimService $claim
    ): JsonResponse {
        $conn = $moduleDb->getModuleConnectionName('taxi');

        try {
            $started = $claim->startReturnLeg($conn, $request->user(), $ride);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => collect($e->errors())->flatten()->first() ?: 'Kan retourrit niet starten.',
                'errors' => $e->errors(),
            ], 422);
        }

        return response()->json([
            'message' => 'Retourrit gestart.',
            'data' => [
                'ride' => TaxiDispatchOfferResource::rideSummary($started),
            ],
        ]);
    }

    public function decline(
        Request $request,
        int $offer,
        ModuleDatabaseService $moduleDb,
        RideClaimService $claim
    ): JsonResponse {
        $conn = $moduleDb->getModuleConnectionName('taxi');

        $validated = $request->validate([
            'decline_reason' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $claim->declineOffer(
                $conn,
                $request->user(),
                $offer,
                isset($validated['decline_reason']) ? (string) $validated['decline_reason'] : null
            );
        } catch (ValidationException $e) {
            return response()->json([
                'message' => collect($e->errors())->flatten()->first(),
                'errors' => $e->errors(),
            ], 422);
        }

        return response()->json(['message' => 'Rit afgewezen.']);
    }

    public function complete(
        Request $request,
        int $ride,
        ModuleDatabaseService $moduleDb,
        RideClaimService $claim,
        TaxiDispatchSettingsService $dispatchSettings,
    ): JsonResponse {
        $conn = $moduleDb->getModuleConnectionName('taxi');
        $validated = $request->validate([
            'track' => ['sometimes', 'array', 'max:1500'],
            'track.*.lat' => ['required', 'numeric', 'between:-90,90'],
            'track.*.lng' => ['required', 'numeric', 'between:-180,180'],
            'track.*.t' => ['nullable', 'numeric'],
        ]);
        $rideModel = RideRequest::on($conn)->find($ride);
        $allowOverdueContractComplete = $rideModel
            && $rideModel->isContractRide()
            && $rideModel->status === RideRequest::STATUS_ACCEPTED
            && $dispatchSettings->scheduledRideIsOverdue(
                $rideModel,
                (int) ($rideModel->company_id ?? 0) > 0 ? (int) $rideModel->company_id : null
            );

        try {
            $completed = $claim->completeRide(
                $conn,
                $request->user(),
                $ride,
                $allowOverdueContractComplete,
                $validated['track'] ?? [],
            );
        } catch (ValidationException $e) {
            return response()->json([
                'message' => collect($e->errors())->flatten()->first() ?: 'Kan rit niet afronden.',
                'errors' => $e->errors(),
            ], 422);
        }

        $isOutboundOnlyComplete = $completed->isReturnTrip()
            && $completed->hasOutboundCompleted()
            && ! $completed->hasReturnLegStarted();

        $message = $isOutboundOnlyComplete
            ? 'Heenrit afgerond. Start de retour of geef deze vrij voor een andere chauffeur.'
            : 'Rit afgerond. Je bent weer beschikbaar voor nieuwe ritten.';

        return response()->json([
            'message' => $message,
            'dropoff_warning' => data_get($completed->booking_payload, 'dropoff_location_check.warning'),
            'data' => [
                'ride' => TaxiDispatchOfferResource::rideSummary($completed),
                'outbound_completed' => $isOutboundOnlyComplete,
            ],
        ]);
    }

    public function proposePickup(
        Request $request,
        int $ride,
        ModuleDatabaseService $moduleDb,
        TaxiPickupProposalService $proposals,
    ): JsonResponse {
        $conn = $moduleDb->getModuleConnectionName('taxi');
        TaxiDispatchSchema::ensurePickupProposalColumns($conn);

        $data = $request->validate([
            'pickup_at' => ['required', 'date'],
        ]);

        try {
            $updated = $proposals->proposeNewPickup(
                $conn,
                $request->user(),
                $ride,
                (string) $data['pickup_at']
            );
        } catch (ValidationException $e) {
            return response()->json([
                'message' => collect($e->errors())->flatten()->first() ?: 'Kan voorstel niet versturen.',
                'errors' => $e->errors(),
            ], 422);
        }

        return response()->json([
            'message' => $updated->isNexaSuiteBooking()
                ? 'Nieuw ophaalmoment voorgesteld aan de klant in de app.'
                : 'Nieuw ophaalmoment voorgesteld aan de klant via WhatsApp.',
            'data' => [
                'ride' => TaxiDispatchOfferResource::rideSummary($updated, true),
            ],
        ]);
    }

    public function archiveOffer(
        Request $request,
        int $offer,
        ModuleDatabaseService $moduleDb,
        RideClaimService $claim,
    ): JsonResponse {
        $conn = $moduleDb->getModuleConnectionName('taxi');
        TaxiDispatchSchema::ensureOfferArchiveColumn($conn);
        TaxiDispatchSchema::ensurePickupProposalColumns($conn);
        $user = $request->user();

        $row = RideDispatchOffer::on($conn)
            ->with('rideRequest')
            ->whereKey($offer)
            ->where('driver_id', $user->id)
            ->first();

        if (! $row) {
            return response()->json(['message' => 'Verlopen rit niet gevonden.'], 404);
        }

        if ($row->archived_at) {
            return response()->json([
                'message' => 'Rit staat al in het archief.',
                'data' => [
                    'offer' => TaxiDispatchOfferResource::fromOffer($row, $row->rideRequest, true),
                ],
            ]);
        }

        $ride = $row->rideRequest;
        $isPendingProposal = $row->status === RideDispatchOffer::STATUS_ACCEPTED
            && $ride
            && (int) $ride->driver_id === (int) $user->id
            && $ride->pickup_proposal_status === RideRequest::PICKUP_PROPOSAL_PENDING;

        if ($isPendingProposal) {
            try {
                $fresh = $claim->archivePendingPickupProposal($conn, $user, (int) $row->id);
            } catch (ValidationException $e) {
                return response()->json([
                    'message' => collect($e->errors())->flatten()->first() ?: 'Kan rit niet archiveren.',
                    'errors' => $e->errors(),
                ], 409);
            }

            return response()->json([
                'message' => 'Rit gearchiveerd. Reageert de klant later, dan komt de rit terug als nieuwe aanvraag.',
                'data' => [
                    'offer' => TaxiDispatchOfferResource::fromOffer($fresh, $fresh->rideRequest, true),
                ],
            ]);
        }

        $isCustomerDeclinedProposal = $row->status === RideDispatchOffer::STATUS_ACCEPTED
            && $ride
            && (int) $ride->driver_id === (int) $user->id
            && $ride->pickup_proposal_status === RideRequest::PICKUP_PROPOSAL_DECLINED;

        if ($isCustomerDeclinedProposal) {
            try {
                $fresh = $claim->archiveCustomerDeclinedPickupProposal($conn, $user, (int) $row->id);
            } catch (ValidationException $e) {
                return response()->json([
                    'message' => collect($e->errors())->flatten()->first() ?: 'Kan rit niet archiveren.',
                    'errors' => $e->errors(),
                ], 409);
            }

            return response()->json([
                'message' => 'Afgewezen rit gearchiveerd.',
                'data' => [
                    'offer' => TaxiDispatchOfferResource::fromOffer($fresh, $fresh->rideRequest, true),
                ],
            ]);
        }

        if (! in_array($row->status, [RideDispatchOffer::STATUS_DECLINED, RideDispatchOffer::STATUS_EXPIRED], true)) {
            return response()->json(['message' => 'Verlopen rit niet gevonden.'], 404);
        }

        $row->update(['archived_at' => now()]);
        $fresh = $row->fresh(['rideRequest']) ?? $row;

        return response()->json([
            'message' => 'Rit gearchiveerd.',
            'data' => [
                'offer' => TaxiDispatchOfferResource::fromOffer($fresh, $fresh->rideRequest, true),
            ],
        ]);
    }

    public function deleteArchivedOffer(
        Request $request,
        int $offer,
        ModuleDatabaseService $moduleDb,
    ): JsonResponse {
        $conn = $moduleDb->getModuleConnectionName('taxi');
        TaxiDispatchSchema::ensureOfferArchiveColumn($conn);
        $user = $request->user();

        $row = RideDispatchOffer::on($conn)
            ->whereKey($offer)
            ->where('driver_id', $user->id)
            ->whereNotNull('archived_at')
            ->whereIn('status', [RideDispatchOffer::STATUS_DECLINED, RideDispatchOffer::STATUS_EXPIRED])
            ->first();

        if (! $row) {
            return response()->json(['message' => 'Gearchiveerde rit niet gevonden.'], 404);
        }

        $row->delete();

        return response()->json([
            'message' => 'Rit verwijderd uit archief.',
        ]);
    }

    public function deleteArchivedOffers(
        Request $request,
        ModuleDatabaseService $moduleDb,
    ): JsonResponse {
        $conn = $moduleDb->getModuleConnectionName('taxi');
        TaxiDispatchSchema::ensureOfferArchiveColumn($conn);
        $user = $request->user();

        $data = $request->validate([
            'offer_ids' => ['required', 'array', 'min:1', 'max:100'],
            'offer_ids.*' => ['integer', 'min:1'],
        ]);

        $ids = array_values(array_unique(array_map('intval', $data['offer_ids'])));

        $deleted = RideDispatchOffer::on($conn)
            ->where('driver_id', $user->id)
            ->whereNotNull('archived_at')
            ->whereIn('status', [RideDispatchOffer::STATUS_DECLINED, RideDispatchOffer::STATUS_EXPIRED])
            ->whereIn('id', $ids)
            ->delete();

        if ($deleted < 1) {
            return response()->json(['message' => 'Geen gearchiveerde ritten gevonden om te verwijderen.'], 404);
        }

        return response()->json([
            'message' => $deleted === 1
                ? '1 rit verwijderd uit archief.'
                : $deleted.' ritten verwijderd uit archief.',
            'data' => [
                'deleted' => $deleted,
            ],
        ]);
    }

    public function archiveCompletedRide(
        Request $request,
        int $ride,
        ModuleDatabaseService $moduleDb,
        DriverCompletedRideArchiveService $archive,
    ): JsonResponse {
        $conn = $moduleDb->getModuleConnectionName('taxi');
        if (! $archive->supportsPayload($conn)) {
            return response()->json(['message' => 'Archiveren is hier niet beschikbaar.'], 422);
        }

        $user = $request->user();
        $row = RideRequest::on($conn)
            ->visibleToDriver((int) $user->id)
            ->whereKey($ride)
            ->where('status', RideRequest::STATUS_COMPLETED)
            ->first();

        if (! $row) {
            return response()->json(['message' => 'Afgeronde rit niet gevonden.'], 404);
        }

        $fresh = $archive->archive($row, (int) $user->id);

        return response()->json([
            'message' => 'Rit naar archief verplaatst.',
            'data' => [
                'ride' => TaxiDispatchOfferResource::rideSummary($fresh, false, false),
            ],
        ]);
    }

    public function unarchiveCompletedRide(
        Request $request,
        int $ride,
        ModuleDatabaseService $moduleDb,
        DriverCompletedRideArchiveService $archive,
    ): JsonResponse {
        $conn = $moduleDb->getModuleConnectionName('taxi');
        if (! $archive->supportsPayload($conn)) {
            return response()->json(['message' => 'Archiveren is hier niet beschikbaar.'], 422);
        }

        $user = $request->user();
        $row = RideRequest::on($conn)
            ->visibleToDriver((int) $user->id)
            ->whereKey($ride)
            ->where('status', RideRequest::STATUS_COMPLETED)
            ->first();

        if (! $row) {
            return response()->json(['message' => 'Afgeronde rit niet gevonden.'], 404);
        }

        $fresh = $archive->unarchive($row, (int) $user->id);

        return response()->json([
            'message' => 'Rit teruggezet onder Ritten.',
            'data' => [
                'ride' => TaxiDispatchOfferResource::rideSummary($fresh, false, false),
            ],
        ]);
    }

    public function deleteArchivedCompletedRides(
        Request $request,
        ModuleDatabaseService $moduleDb,
        DriverCompletedRideArchiveService $archive,
    ): JsonResponse {
        $conn = $moduleDb->getModuleConnectionName('taxi');
        if (! $archive->supportsPayload($conn)) {
            return response()->json(['message' => 'Verwijderen uit archief is hier niet beschikbaar.'], 422);
        }

        $user = $request->user();
        $data = $request->validate([
            'ride_ids' => ['required', 'array', 'min:1', 'max:100'],
            'ride_ids.*' => ['integer', 'min:1'],
        ]);
        $ids = array_values(array_unique(array_map('intval', $data['ride_ids'])));

        $rides = RideRequest::on($conn)
            ->visibleToDriver((int) $user->id)
            ->where('status', RideRequest::STATUS_COMPLETED)
            ->whereIn('id', $ids)
            ->get();

        $deleted = 0;
        foreach ($rides as $ride) {
            $archive->markDeleted($ride, (int) $user->id);
            $deleted++;
        }

        if ($deleted < 1) {
            return response()->json(['message' => 'Geen gearchiveerde ritten gevonden om te verwijderen.'], 404);
        }

        return response()->json([
            'message' => $deleted === 1
                ? '1 rit verwijderd uit archief.'
                : $deleted.' ritten verwijderd uit archief.',
            'data' => [
                'deleted' => $deleted,
            ],
        ]);
    }

    private function resolveDriverVehicleId(Request $request, string $conn, int $driverId): ?int
    {
        $fromRequest = (int) $request->input('vehicle_id', 0);
        if ($fromRequest > 0) {
            return $fromRequest;
        }

        return DriverAvailability::vehicleIdForDriver($conn, $driverId);
    }

    /**
     * @return array{
     *   enabled: bool,
     *   mode: string,
     *   can_hand_over: bool,
     *   partners: list<array{id: int, name: string}>
     * }
     */
    private function networkMetaForCompany(int $companyId): array
    {
        $settings = app(TaxiDispatchSettingsService::class);
        $enabled = $companyId > 0 && $settings->networkEnabled($companyId);
        $mode = $enabled ? $settings->networkMode($companyId) : TaxiDispatchSettingsService::NETWORK_MODE_OFF;
        $partners = [];

        if ($enabled && $mode !== TaxiDispatchSettingsService::NETWORK_MODE_OFF) {
            $partnerIds = $settings->networkPartnerCompanyIds($companyId);
            if ($partnerIds !== []) {
                $names = app(TaxiNetworkPartnershipService::class)
                    ->acceptedAsOwner($companyId)
                    ->mapWithKeys(fn ($p) => [
                        (int) $p->partner_company_id => (string) ($p->partnerCompany?->name ?: ('Partner #'.$p->partner_company_id)),
                    ])
                    ->all();

                foreach ($partnerIds as $partnerId) {
                    $partners[] = [
                        'id' => (int) $partnerId,
                        'name' => $names[(int) $partnerId] ?? ('Partner #'.$partnerId),
                    ];
                }
            }
        }

        return [
            'enabled' => $enabled && $mode !== TaxiDispatchSettingsService::NETWORK_MODE_OFF,
            'mode' => $mode,
            'can_hand_over' => $enabled
                && $mode !== TaxiDispatchSettingsService::NETWORK_MODE_OFF
                && $partners !== [],
            'partners' => $partners,
        ];
    }

    public function chat(
        Request $request,
        int $ride,
        ModuleDatabaseService $moduleDb,
        RideChatService $chat
    ): JsonResponse {
        $conn = $moduleDb->getModuleConnectionName('taxi');
        $driver = $request->user();
        $vehicleId = DriverAvailability::vehicleIdForDriver($conn, (int) $driver->id);
        $model = RideRequest::on($conn)->find($ride);

        if (! $model || ! $model->isVisibleToDriver((int) $driver->id, $vehicleId)) {
            return response()->json(['message' => 'Rit niet gevonden.'], 404);
        }

        // Openen van chat = gelezen voor de chauffeur.
        $chat->markRead($model, 'driver');

        return response()->json([
            'success' => true,
            'data' => [
                'allowed' => $chat->communicationAllowed($model),
                'messages' => $chat->messages($model),
                'customer_name' => (string) ($model->customer_name ?? ''),
                'unread_count' => 0,
            ],
        ]);
    }

    public function sendChat(
        Request $request,
        int $ride,
        ModuleDatabaseService $moduleDb,
        RideChatService $chat
    ): JsonResponse {
        $data = $request->validate([
            'body' => 'required|string|min:1|max:2000',
            // Client mag weglaten; server maakt UUID. Oude apps stuurden soms d-timestamp.
            'client_message_id' => 'nullable|string|max:64',
        ]);

        $conn = $moduleDb->getModuleConnectionName('taxi');
        $driver = $request->user();
        $vehicleId = DriverAvailability::vehicleIdForDriver($conn, (int) $driver->id);
        $model = RideRequest::on($conn)->find($ride);

        if (! $model || ! $model->isVisibleToDriver((int) $driver->id, $vehicleId)) {
            return response()->json(['message' => 'Rit niet gevonden.'], 404);
        }

        if (! $chat->communicationAllowed($model)) {
            return response()->json([
                'message' => 'Chat is alleen beschikbaar tijdens een gekoppelde rit.',
            ], 409);
        }

        $messages = $chat->append(
            $model,
            'driver',
            (string) $data['body'],
            isset($data['client_message_id']) ? (string) $data['client_message_id'] : null
        );

        return response()->json([
            'success' => true,
            'data' => [
                'allowed' => true,
                'messages' => $messages,
            ],
        ]);
    }
}
