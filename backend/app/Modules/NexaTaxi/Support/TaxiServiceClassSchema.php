<?php

namespace App\Modules\NexaTaxi\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class TaxiServiceClassSchema
{
    /** @var array<string, true> */
    private static array $ready = [];

    public static function ensure(string $conn): void
    {
        if (isset(self::$ready[$conn])) {
            return;
        }
        self::$ready[$conn] = true;

        if (! Schema::connection($conn)->hasTable('vehicles')) {
            return;
        }
        if (Schema::connection($conn)->hasColumn('vehicles', 'service_class')) {
            return;
        }

        Schema::connection($conn)->table('vehicles', function (Blueprint $table) {
            $table->string('service_class', 32)->nullable()->index();
        });
    }
}
