<?php

namespace App\Modules\NexaTaxi;

use App\Modules\Base\Module as BaseModule;
use App\Modules\NexaTaxi\Support\TaxiDispatchAccess;
use App\Services\MarketplaceCompanyRegistrationService;
use App\Support\TenantPackageCapability;

class Module extends BaseModule
{
    public function getName(): string
    {
        return 'taxi';
    }

    public function getDisplayName(): string
    {
        return 'Nexa Taxi';
    }

    public function getVersion(): string
    {
        return '1.0.33';
    }

    public function getDescription(): string
    {
        return 'Boek eenvoudig een taxi met Nexa Taxi.';
    }

    /**
     * Schema voor deze module (gebruikt voor DB-connectie bij PostgreSQL).
     */
    public function getSchemaName(): ?string
    {
        return 'nexa_taxi';
    }

    public function getIcon(): string
    {
        return 'ki-filled ki-car';
    }

    public function registerMenuItems(): array
    {
        return [
            [
                'key' => 'vehicles',
                'title' => 'Voertuigen',
                'route' => 'admin.taxi.vehicles.index',
                'icon' => 'ki-filled ki-car',
                'permission' => 'vehicles.view',
                'order' => 10,
            ],
            [
                'key' => 'baggage_fit',
                'title' => 'Bagage',
                'route' => 'admin.taxi.baggage.edit',
                'icon' => 'ki-filled ki-briefcase',
                'super_admin_only' => true,
                'order' => 12,
            ],
            [
                'key' => 'tarieven',
                'title' => 'Tarieven',
                'route' => 'admin.taxi.tarieven.edit',
                'icon' => 'ki-filled ki-dollar',
                'permission' => 'rates.view',
                'permission_any' => ['rates.view', 'vehicles.view'], // toon ook voor company admin met alleen vehicles.view
                'hide_for_package_keys' => [MarketplaceCompanyRegistrationService::PACKAGE_KEY],
                'order' => 15,
            ],
            [
                'key' => 'ride_requests',
                'title' => 'Ritten',
                'route' => 'admin.taxi.ride_requests.index',
                'icon' => 'ki-filled ki-calendar',
                'permission' => 'rides.view',
                'order' => 20,
            ],
            [
                'key' => 'complaints',
                'title' => 'Klachten',
                'route' => 'admin.taxi.complaints.index',
                'icon' => 'ki-filled ki-message-text-2',
                'permission_any' => ['complaints.view', 'complaints.manage'],
                'order' => 25,
                'children' => [
                    [
                        'title' => 'Overzicht',
                        'route' => 'admin.taxi.complaints.index',
                        'permission_any' => ['complaints.view', 'complaints.manage'],
                    ],
                    [
                        'title' => 'Geblokkeerde chauffeurs',
                        'route' => 'admin.taxi.complaints.blocked',
                        'permission_any' => ['complaints.view', 'complaints.manage'],
                    ],
                ],
            ],
            [
                'key' => 'dispatch_settings',
                'title' => 'Chauffeur dispatch',
                'route' => 'admin.taxi.dispatch_settings.edit',
                'icon' => 'ki-filled ki-phone',
                'permission_any' => TaxiDispatchAccess::dispatchMenuPermissions(),
                'package_capability' => TenantPackageCapability::DISPATCH,
                'order' => 21,
            ],
            [
                'key' => 'driver_schedules',
                'title' => 'Chauffeurplanning',
                'route' => 'admin.taxi.driver_schedules.index',
                'icon' => 'ki-filled ki-time',
                'permission' => 'rides.view',
                'order' => 22,
            ],
            [
                'key' => 'transport_customers',
                'title' => 'Contractvervoer',
                'route' => 'admin.taxi.transport_customers.index',
                'icon' => 'ki-filled ki-people',
                'permission' => 'rides.view',
                'package_capability' => TenantPackageCapability::CONTRACT_TRANSPORT,
                'order' => 23,
                'children' => [
                    [
                        'title' => 'Klanten & abonnementen',
                        'route' => 'admin.taxi.transport_customers.index',
                    ],
                    [
                        'title' => 'Uitgevoerde ritten',
                        'route' => 'admin.taxi.transport_rides.index',
                    ],
                    [
                        'title' => 'Weekplanning',
                        'route' => 'admin.taxi.transport_planning.index',
                    ],
                    [
                        'title' => 'Uitzonderingen',
                        'route' => 'admin.taxi.transport_schedule_exceptions.index',
                    ],
                ],
            ],
            [
                'key' => 'gps_tracking',
                'title' => 'GPS-tracker',
                'route' => 'admin.taxi.gps_tracking.index',
                'icon' => 'ki-filled ki-geolocation',
                'permission_any' => ['gps_tracking.view', 'gps_tracking_settings.view'],
                'package_capability' => TenantPackageCapability::GPS_TRACKING,
                'order' => 24,
                'children' => [
                    [
                        'title' => 'Voertuigen',
                        'route' => 'admin.taxi.gps_tracking.index',
                        'permission_any' => ['gps_tracking.view'],
                    ],
                    [
                        'title' => 'Configuratie',
                        'route' => 'admin.taxi.gps_tracking.settings',
                        'permission_any' => ['gps_tracking_settings.view'],
                    ],
                ],
            ],
            [
                'key' => 'ai_chatbot',
                'title' => 'AI-chatbot',
                'route' => 'admin.taxi.knowledge_documents.index',
                'icon' => 'ki-filled ki-technology-2',
                'permission' => 'ai_chatbot.view',
                'super_admin_only' => true,
                'order' => 30,
                'children' => [
                    [
                        'title' => 'Kennisbank',
                        'route' => 'admin.taxi.knowledge_documents.index',
                    ],
                    [
                        'title' => 'Instellingen',
                        'route' => 'admin.taxi.ai_chatbot.settings.edit',
                        'permission_any' => ['ai_chatbot.update', 'rides.update', 'vehicles.update'],
                    ],
                ],
            ],
        ];
    }

    public function registerPermissions(): array
    {
        return [
            'vehicles.view',
            'vehicles.create',
            'vehicles.update',
            'vehicles.delete',
            'rates.view',
            'rates.update',
            'rides.view',
            'rides.create',
            'rides.update',
            'rides.delete',
            'ai_chatbot.view',
            'ai_chatbot.create',
            'ai_chatbot.update',
            'ai_chatbot.delete',
            'earnings.view',
            'earnings.view_month',
            'complaints.view',
            'complaints.manage',
        ];
    }
}
