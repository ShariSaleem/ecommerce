<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddDeliveryChargeToOrdersTable extends Migration
{
    public function up()
    {
        if (!Schema::hasColumn('orders', 'delivery_charge')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->float('delivery_charge')->nullable()->default(0)->after('sub_total');
            });
        }
    }

    public function down()
    {
        if (Schema::hasColumn('orders', 'delivery_charge')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropColumn('delivery_charge');
            });
        }
    }
}
