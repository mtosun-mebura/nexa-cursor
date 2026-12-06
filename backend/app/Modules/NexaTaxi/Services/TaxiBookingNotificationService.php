<?php

namespace App\Modules\NexaTaxi\Services;

use App\Models\Company;
use App\Models\TenantCustomerEmail;
use App\Modules\NexaTaxi\Models\RideRequest;
use App\Modules\NexaTaxi\Models\RideRequestNotificationLog;
use App\Services\CompanyEmailLogoService;
use App\Services\EnvService;
use App\Services\TenantCustomerMailService;
use App\Services\WhatsAppBookingMessageComposer;
use App\Services\WhatsAppBusinessService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class TaxiBookingNotificationService
{
    public const LOG_CONTEXT_CUSTOMER_BOOKING = 'customer_booking';

    public function __construct(
        protected EnvService $env,
        protected WhatsAppBusinessService $whatsapp,
        protected TaxiBookingSummaryText $summaryText,
        protected TaxiDriverEligibilityService $drivers,
        protected TaxiDispatchSettingsService $dispatchSettings,
        protected TaxiRideNotificationLogService $notificationLogs,
        protected WhatsAppBookingMessageComposer $bookingMessageComposer
    ) {}

    /**
     * @param  array{
     *     stopovers?: list<string>,
     *     return_at?: string|null,
     *     section_config?: array<string, mixed>,
     *     settings_company_id?: int|null,
     *     skip_customer_email?: bool
     * }  $context
     */
    public function notifyNewRide(string $conn, RideRequest $ride, array $context = []): void
    {
        $companyId = (int) ($ride->company_id ?? 0);
        $candidateIds = $ride->marketplaceCandidateCompanyIds();
        $demo = app(\App\Services\NexaDemoAccountService::class);
        if ($companyId > 0 && $demo->isDemoCompanyId($companyId)) {
            Log::info('Demo company: booking notifications skipped', ['ride_id' => $ride->id]);

            return;
        }
        // Bedrijf/chauffeur blijven NL; klantmail bouwt de samenvatting opnieuw in de app-taal.
        $summary = \App\Modules\NexaTaxi\Support\CustomerMailLocale::runWith(
            'nl',
            fn () => $this->summaryText->build($ride, $context)
        );

        $settingsCompanyId = $this->resolveSettingsCompanyId(
            $companyId > 0 ? $companyId : null,
            isset($context['settings_company_id']) ? (int) $context['settings_company_id'] : null
        );
        if (($settingsCompanyId === null || $settingsCompanyId <= 0) && $candidateIds !== []) {
            $settingsCompanyId = $candidateIds[0];
        }

        // E-mail eerst: mag niet wachten op trage/timeoutende WhatsApp-calls.
        if (! (bool) ($context['skip_customer_email'] ?? false)) {
            $this->sendCustomerBookingEmail($conn, $ride, $summary, $settingsCompanyId);
        }
        $this->sendCustomerBookingWhatsapp($conn, $ride, $settingsCompanyId, $context);

        // Marktplaats loopt via de dispatch-app. E-mail naar chauffeurs alleen bij een websiteboeking.
        $driverEmailAllowed = ! $ride->isNexaSuiteBooking();
        if (! $driverEmailAllowed) {
            $this->notificationLogs->recordDriverEmailsSkipped(
                $conn,
                (int) $ride->id,
                'Marktplaatsboeking: chauffeurs krijgen de rit via de dispatch-app, geen e-mail.'
            );
        }

        $companyNotifyIds = $companyId > 0 ? [$companyId] : $candidateIds;
        foreach ($companyNotifyIds as $notifyCompanyId) {
            if ($demo->isDemoCompanyId((int) $notifyCompanyId)) {
                continue;
            }
            $this->sendCompanyBookingWhatsapp($conn, $ride, $summary, (int) $notifyCompanyId, $context);
            if ($driverEmailAllowed) {
                $this->sendDriverEmails($conn, (int) $notifyCompanyId, $ride, $summary, (int) $notifyCompanyId);
            }
        }
    }

    protected function resolveSettingsCompanyId(?int $companyId, ?int $fallbackCompanyId = null): ?int
    {
        if ($companyId !== null && $companyId > 0) {
            return $companyId;
        }

        if ($fallbackCompanyId !== null && $fallbackCompanyId > 0) {
            return $fallbackCompanyId;
        }

        if (app()->bound('resolved_tenant_id')) {
            $resolvedTenantId = (int) app('resolved_tenant_id');
            if ($resolvedTenantId > 0) {
                return $resolvedTenantId;
            }
        }

        return null;
    }

    public function whatsappAutoSendEnabled(?int $companyId = null): bool
    {
        // Zodra de tenant WhatsApp Business API-token + phone number ID heeft: server-side verzenden.
        return $this->whatsapp->isConfigured($companyId);
    }

    /**
     * Token aanwezig (ook zonder Phone Number ID) → nooit browser-redirect naar WhatsApp.
     */
    public function whatsappApiTokenPresent(?int $companyId = null): bool
    {
        return $this->whatsapp->hasApiToken($companyId);
    }

    public function whatsappClientClickToChatEnabled(?int $companyId = null): bool
    {
        // Business API in gebruik (of token al ingevuld): geen wa.me / api.whatsapp.com popup.
        if ($this->whatsappApiTokenPresent($companyId) || $this->whatsappAutoSendEnabled($companyId)) {
            return false;
        }

        if (! $this->dispatchSettings->bookingWhatsappClickToChatEnabled($companyId)) {
            return false;
        }

        return $this->dispatchSettings->bookingWhatsappNumber($companyId) !== '';
    }

    /**
     * @param  array{stopovers?: list<string>, return_at?: string|null, section_config?: array<string, mixed>}  $context
     */
    private function sendCompanyBookingWhatsapp(
        string $conn,
        RideRequest $ride,
        string $summary,
        ?int $companyId,
        array $context = []
    ): void {
        $rideId = (int) $ride->id;

        if ($ride->isNexaSuiteBooking()) {
            $this->notificationLogs->recordWhatsappSkipped(
                $conn,
                $rideId,
                'Marktplaats-rit gaat via de app, niet via WhatsApp.'
            );

            return;
        }

        if (! $this->dispatchSettings->companyBookingWhatsappNotifyEnabled($companyId)) {
            return;
        }

        if (! $this->whatsapp->isConfigured($companyId)) {
            $this->notificationLogs->recordWhatsappSkipped(
                $conn,
                $rideId,
                'WhatsApp Business API is niet geconfigureerd voor bedrijfsboekingsmeldingen.'
            );

            return;
        }

        $recipient = $this->dispatchSettings->companyBookingWhatsappNotifyNumber($companyId);
        if ($recipient === '') {
            $this->notificationLogs->recordWhatsappSkipped(
                $conn,
                $rideId,
                'Geen WhatsApp-nummer bedrijf ingesteld (Instellingen → WhatsApp tenant).'
            );

            return;
        }

        $composed = $this->bookingMessageComposer->compose($ride, $context, $companyId, 'dispatch');
        $result = $this->whatsapp->sendBookingNotification(
            $recipient,
            $composed['fallback_body'] !== '' ? $composed['fallback_body'] : $summary,
            $companyId,
            'dispatch',
            $composed['template_params']
        );
        if ($result['ok'] ?? false) {
            $this->notificationLogs->recordWhatsappSent($conn, $rideId, $recipient, $result['meta'] ?? null);
        } else {
            $error = (string) ($result['error'] ?? 'Onbekende fout');
            $this->notificationLogs->recordWhatsappFailed($conn, $rideId, $recipient, $error);
            Log::warning('WhatsApp boeking naar bedrijf niet verzonden.', [
                'ride_request_id' => $rideId,
                'company_id' => $companyId,
                'error' => $error,
            ]);
        }
    }

    /**
     * @param  array{stopovers?: list<string>, return_at?: string|null, section_config?: array<string, mixed>}  $context
     */
    private function sendCustomerBookingWhatsapp(
        string $conn,
        RideRequest $ride,
        ?int $companyId,
        array $context = []
    ): void {
        $rideId = (int) $ride->id;

        // Native app: status/bevestiging in de app. Website-marktplaats: wel WhatsApp-bevestiging.
        if ($ride->isCustomerAppMarketplaceBooking()) {
            $this->notificationLogs->record(
                $conn,
                $rideId,
                RideRequestNotificationLog::CHANNEL_WHATSAPP,
                RideRequestNotificationLog::STATUS_SKIPPED,
                (string) ($ride->customer_name ?: 'Klant'),
                trim((string) ($ride->customer_phone ?? '')) ?: null,
                null,
                self::LOG_CONTEXT_CUSTOMER_BOOKING.': App-boeking: bevestiging via de app, niet via WhatsApp.'
            );

            return;
        }

        if (! $this->whatsapp->isConfigured($companyId)) {
            $this->notificationLogs->record(
                $conn,
                $rideId,
                RideRequestNotificationLog::CHANNEL_WHATSAPP,
                RideRequestNotificationLog::STATUS_SKIPPED,
                (string) ($ride->customer_name ?: 'Klant'),
                trim((string) ($ride->customer_phone ?? '')) ?: null,
                null,
                self::LOG_CONTEXT_CUSTOMER_BOOKING.': WhatsApp Business API is niet geconfigureerd (platform token + Phone Number ID).'
            );

            return;
        }

        $phone = trim((string) ($ride->customer_phone ?? ''));
        if ($phone === '') {
            $this->notificationLogs->record(
                $conn,
                $rideId,
                RideRequestNotificationLog::CHANNEL_WHATSAPP,
                RideRequestNotificationLog::STATUS_SKIPPED,
                (string) ($ride->customer_name ?: 'Klant'),
                null,
                null,
                self::LOG_CONTEXT_CUSTOMER_BOOKING.': Geen klanttelefoon op de rit.'
            );

            return;
        }

        $customerName = trim((string) ($ride->customer_name ?: 'klant'));
        $composed = $this->bookingMessageComposer->compose($ride, $context, $companyId, 'customer');
        $body = $composed['fallback_body'] !== ''
            ? $composed['fallback_body']
            : ("Beste {$customerName},\n\n"
                ."Bedankt voor uw taxiboeking #{$rideId}.\n\n"
                .$this->summaryText->build($ride, $context)."\n\n"
                .'We houden u op de hoogte via WhatsApp.');

        $result = $this->whatsapp->sendBookingNotification(
            $phone,
            $body,
            $companyId,
            'customer',
            $composed['template_params']
        );
        if ($result['ok'] ?? false) {
            $this->notificationLogs->record(
                $conn,
                $rideId,
                RideRequestNotificationLog::CHANNEL_WHATSAPP,
                RideRequestNotificationLog::STATUS_SENT,
                $customerName !== '' ? $customerName : 'Klant',
                $phone,
                null,
                self::LOG_CONTEXT_CUSTOMER_BOOKING,
                $result['meta'] ?? null
            );
        } else {
            $error = (string) ($result['error'] ?? 'Onbekende fout');
            $this->notificationLogs->record(
                $conn,
                $rideId,
                RideRequestNotificationLog::CHANNEL_WHATSAPP,
                RideRequestNotificationLog::STATUS_FAILED,
                $customerName !== '' ? $customerName : 'Klant',
                $phone,
                null,
                self::LOG_CONTEXT_CUSTOMER_BOOKING.': '.$error
            );
            Log::warning('WhatsApp klantbevestiging boeking niet verzonden.', [
                'ride_request_id' => $rideId,
                'company_id' => $companyId,
                'error' => $error,
            ]);
        }
    }

    private function sendDriverEmails(
        string $conn,
        int $companyId,
        RideRequest $ride,
        string $summary,
        ?int $settingsCompanyId
    ): void {
        $rideId = (int) $ride->id;

        if ($ride->isNexaSuiteBooking()) {
            $this->notificationLogs->recordDriverEmailsSkipped(
                $conn,
                $rideId,
                'Marktplaatsboeking: chauffeurs krijgen de rit via de dispatch-app, geen e-mail.'
            );

            return;
        }

        if ($companyId <= 0) {
            $this->notificationLogs->recordDriverEmailsSkipped(
                $conn,
                $rideId,
                'Geen bedrijf gekoppeld aan deze rit.'
            );

            return;
        }

        if (! $this->dispatchSettings->bookingDriverEmailEnabled($settingsCompanyId)) {
            $this->notificationLogs->recordDriverEmailsSkipped(
                $conn,
                $rideId,
                'E-mail naar chauffeurs staat uit in chauffeur-dispatch.'
            );

            return;
        }

        $recipients = $this->drivers
            ->buildChauffeurQuery($companyId)
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->get(['id', 'email', 'first_name', 'last_name']);

        if ($recipients->isEmpty()) {
            $this->notificationLogs->recordDriverEmailsSkipped(
                $conn,
                $rideId,
                'Geen chauffeurs met een geldig e-mailadres gevonden.'
            );

            return;
        }

        $this->env->applyMailConfigToRuntime();
        $from = $this->env->resolveMailFromHeaders();
        $fromAddress = $from['from_address'];
        $fromName = $from['from_name'];
        $smtpUsername = $from['smtp_username'];
        $subject = 'Nieuwe taxirit #'.$ride->id;
        $pickupAt = $ride->pickup_at
            ? $ride->pickup_at->timezone(config('app.timezone', 'Europe/Amsterdam'))->format('d-m-Y H:i')
            : '—';

        foreach ($recipients as $driver) {
            $email = trim((string) $driver->email);
            $driverName = trim(($driver->first_name ?? '').' '.($driver->last_name ?? ''));
            if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $this->notificationLogs->recordDriverEmailFailed(
                    $conn,
                    $rideId,
                    (int) $driver->id,
                    $driverName !== '' ? $driverName : 'Chauffeur #'.$driver->id,
                    $email,
                    'Ongeldig e-mailadres.'
                );

                continue;
            }

            try {
                $brand = $this->companyBrand($companyId);
                $html = view('emails.taxi-ride-request-driver', [
                    'driver_name' => $driverName,
                    'ride_id' => $ride->id,
                    'pickup_at' => $pickupAt,
                    'pickup_address' => \App\Modules\NexaTaxi\Support\RidePlaceName::formatPickup($ride),
                    'dropoff_address' => \App\Modules\NexaTaxi\Support\RidePlaceName::formatDropoff($ride),
                    'customer_name' => $ride->customer_name,
                    'customer_phone' => $ride->customer_phone,
                    'customer_email' => $ride->customer_email,
                    'quoted_price' => $ride->quoted_price,
                    'summary_text' => $summary,
                    'company_name' => $brand['name'],
                    'logoHtml' => CompanyEmailLogoService::HTML_PLACEHOLDER,
                ])->render();

                Mail::send([], [], function ($mailMessage) use ($email, $driverName, $subject, $fromAddress, $fromName, $smtpUsername, $ride, $html, $brand) {
                    $htmlBody = app(CompanyEmailLogoService::class)->embedInHtml(
                        $html,
                        $mailMessage,
                        $brand['id'],
                        $brand['name']
                    );
                    $mailMessage->to($email, $driverName)
                        ->subject($subject)
                        ->from($fromAddress, $fromName)
                        ->html($htmlBody);

                    if ($ride->customer_email) {
                        $mailMessage->replyTo($ride->customer_email, (string) ($ride->customer_name ?: ''));
                    }

                    if ($smtpUsername !== '') {
                        try {
                            $symfonyMessage = $mailMessage->getSymfonyMessage();
                            $symfonyMessage->getHeaders()->remove('Sender');
                            $symfonyMessage->getHeaders()->addMailboxHeader('Sender', $smtpUsername);
                        } catch (\Throwable) {
                            // Sender header is optioneel
                        }
                    }
                });

                $this->notificationLogs->recordDriverEmailSent(
                    $conn,
                    $rideId,
                    (int) $driver->id,
                    $driverName !== '' ? $driverName : 'Chauffeur #'.$driver->id,
                    $email
                );
            } catch (\Throwable $e) {
                $this->notificationLogs->recordDriverEmailFailed(
                    $conn,
                    $rideId,
                    (int) $driver->id,
                    $driverName !== '' ? $driverName : 'Chauffeur #'.$driver->id,
                    $email,
                    $e->getMessage()
                );
                Log::warning('Chauffeur-e-mail rit niet verzonden.', [
                    'ride_request_id' => $rideId,
                    'driver_id' => $driver->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * Directe klantbevestiging (sync), los van WhatsApp/chauffeur-notificaties.
     *
     * @param  array{stopovers?: list<string>, return_at?: string|null, section_config?: array<string, mixed>, settings_company_id?: int|null}  $context
     */
    public function notifyCustomerBookingEmail(string $conn, RideRequest $ride, array $context = []): void
    {
        $companyId = (int) ($ride->company_id ?? 0);
        $demo = app(\App\Services\NexaDemoAccountService::class);
        if ($companyId > 0 && $demo->isDemoCompanyId($companyId)) {
            return;
        }

        $candidateIds = $ride->marketplaceCandidateCompanyIds();
        $settingsCompanyId = $this->resolveSettingsCompanyId(
            $companyId > 0 ? $companyId : null,
            isset($context['settings_company_id']) ? (int) $context['settings_company_id'] : null
        );
        if (($settingsCompanyId === null || $settingsCompanyId <= 0) && $candidateIds !== []) {
            $settingsCompanyId = $candidateIds[0];
        }

        $summary = \App\Modules\NexaTaxi\Support\CustomerMailLocale::runWith(
            'nl',
            fn () => $this->summaryText->build($ride, $context)
        );

        $this->sendCustomerBookingEmail($conn, $ride, $summary, $settingsCompanyId);
    }

    private function sendCustomerBookingEmail(
        string $conn,
        RideRequest $ride,
        string $summary,
        ?int $settingsCompanyId
    ): void {
        $rideId = (int) $ride->id;

        if (! $this->dispatchSettings->bookingCustomerEmailEnabled($settingsCompanyId)) {
            $this->notificationLogs->record(
                $conn,
                $rideId,
                RideRequestNotificationLog::CHANNEL_EMAIL,
                RideRequestNotificationLog::STATUS_SKIPPED,
                'Klant',
                null,
                null,
                self::LOG_CONTEXT_CUSTOMER_BOOKING.': E-mail naar klant bij boeking staat uit in chauffeur-dispatch.'
            );

            return;
        }

        $email = trim((string) ($ride->customer_email ?? ''));
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->notificationLogs->record(
                $conn,
                $rideId,
                RideRequestNotificationLog::CHANNEL_EMAIL,
                RideRequestNotificationLog::STATUS_SKIPPED,
                (string) ($ride->customer_name ?: 'Klant'),
                $email !== '' ? $email : null,
                null,
                self::LOG_CONTEXT_CUSTOMER_BOOKING.': Geen geldig klant-e-mailadres op de rit.'
            );

            return;
        }

        $locale = \App\Modules\NexaTaxi\Support\CustomerMailLocale::forRide($ride);
        $customerName = trim((string) ($ride->customer_name ?: ''));
        $brand = $this->companyBrand($settingsCompanyId);
        $cancelUrl = app(TaxiRideCancellationService::class)->customerCancelUrl($ride);

        [$subject, $html] = \App\Modules\NexaTaxi\Support\CustomerMailLocale::runWith($locale, function () use ($ride, $settingsCompanyId, $customerName, $brand, $cancelUrl) {
            $pickupAt = $ride->pickup_at
                ? $ride->pickup_at->timezone(config('app.timezone', 'Europe/Amsterdam'))->format('d-m-Y H:i')
                : '—';
            $subject = __('Bevestiging van uw taxiboeking #:id', ['id' => $ride->id]);
            $html = view('emails.taxi-ride-booking-customer', [
                'customer_name' => $customerName,
                'ride_id' => $ride->id,
                'pickup_at' => $pickupAt,
                'pickup_address' => \App\Modules\NexaTaxi\Support\RidePlaceName::formatPickup($ride),
                'dropoff_address' => \App\Modules\NexaTaxi\Support\RidePlaceName::formatDropoff($ride),
                'quoted_price' => $ride->quoted_price,
                'summary_text' => $this->summaryText->build($ride),
                'company_name' => $brand['name'],
                'company_website_url' => \App\Support\EmailCardHtml::primaryWebsiteUrlForCompany($settingsCompanyId),
                'logoHtml' => CompanyEmailLogoService::HTML_PLACEHOLDER,
                'cancel_url' => $cancelUrl,
                'was_paid' => $ride->payment_status === RideRequest::PAYMENT_STATUS_PAID,
                // Mijn Taxi-portaal is voor tenant-websiteboekingen, niet voor marktplaats.
                'portal_login_url' => $ride->isNexaSuiteBooking()
                    ? null
                    : route('login', [
                        'code_login' => 1,
                        'intended' => route('taxi.portal.dashboard'),
                    ]),
            ])->render();

            return [$subject, $html];
        });

        $payload = [
            'company_id' => $settingsCompanyId,
            'type' => TenantCustomerEmail::TYPE_BOOKING,
            'to_email' => $email,
            'to_name' => $customerName !== '' ? $customerName : null,
            'subject' => $subject,
            'html' => $html,
            'related_type' => 'ride_request',
            'related_id' => $rideId,
        ];

        if (! $this->env->isMailDeliverableToInbox($settingsCompanyId)) {
            $this->notificationLogs->record(
                $conn,
                $rideId,
                RideRequestNotificationLog::CHANNEL_EMAIL,
                RideRequestNotificationLog::STATUS_SKIPPED,
                $customerName !== '' ? $customerName : 'Klant',
                $email,
                null,
                self::LOG_CONTEXT_CUSTOMER_BOOKING.': Geen bruikbare SMTP-configuratie voor deze tenant.'
            );
            Log::warning('Klant-e-mail boeking niet verstuurd: geen bruikbare SMTP.', [
                'ride_request_id' => $rideId,
                'company_id' => $settingsCompanyId,
            ]);
            app(TenantCustomerMailService::class)->record(
                $payload,
                TenantCustomerEmail::STATUS_FAILED,
                'Geen bruikbare SMTP-configuratie voor deze tenant.'
            );

            return;
        }

        $record = app(TenantCustomerMailService::class)->send($payload);

        if ($record->status === TenantCustomerEmail::STATUS_SENT) {
            $this->notificationLogs->record(
                $conn,
                $rideId,
                RideRequestNotificationLog::CHANNEL_EMAIL,
                RideRequestNotificationLog::STATUS_SENT,
                $customerName !== '' ? $customerName : 'Klant',
                $email,
                null,
                self::LOG_CONTEXT_CUSTOMER_BOOKING
            );

            return;
        }

        $this->notificationLogs->record(
            $conn,
            $rideId,
            RideRequestNotificationLog::CHANNEL_EMAIL,
            RideRequestNotificationLog::STATUS_FAILED,
            $customerName !== '' ? $customerName : 'Klant',
            $email,
            null,
            self::LOG_CONTEXT_CUSTOMER_BOOKING.': '.($record->error_message ?? 'verzending mislukt')
        );
        Log::warning('Klant-e-mail boeking niet verzonden.', [
            'ride_request_id' => $rideId,
            'error' => $record->error_message,
        ]);
    }

    /**
     * @return array{id: int|null, name: string}
     */
    private function companyBrand(?int $companyId): array
    {
        if ($companyId === null || $companyId <= 0) {
            return ['id' => null, 'name' => 'NEXA Suite'];
        }

        $name = trim((string) (Company::query()->find($companyId)?->name ?? ''));

        return [
            'id' => $companyId,
            'name' => $name !== '' ? $name : 'NEXA Suite',
        ];
    }
}
