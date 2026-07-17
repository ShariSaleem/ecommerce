<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

class UpdatePaymentMethodEnumOnOrdersTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        // First, normalize any old values (e.g. 'paypal') to a safe default
        DB::table('orders')
            ->whereNotIn('payment_method', ['cod', 'jazzcash', 'easypaisa'])
            ->update(['payment_method' => 'cod']);

        // Then update payment_method enum to support cash on delivery, JazzCash, and EasyPaisa
        DB::statement("ALTER TABLE `orders` MODIFY `payment_method` ENUM('cod','jazzcash','easypaisa') NOT NULL DEFAULT 'cod'");
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        // Revert back to the original enum definition
        DB::statement("ALTER TABLE `orders` MODIFY `payment_method` ENUM('cod','paypal') NOT NULL DEFAULT 'cod'");
    }
}

