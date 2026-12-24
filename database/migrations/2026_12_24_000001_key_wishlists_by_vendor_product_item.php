<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Wishlist rows with a vendor_product_item_id represent distinct store
     * listings. The previous user/session + product_id indexes rejected a
     * second listing whenever two vendors shared the same catalog product.
     * The item-specific unique indexes were added in the earlier migration.
     */
    public function up(): void
    {
        Schema::table('wishlists', function (Blueprint $table) {
            $table->dropUnique('wishlists_user_id_product_id_unique');
            $table->dropUnique('wishlists_session_id_product_id_unique');
        });
    }

    /**
     * Restoring the old indexes can fail if users have saved the same catalog
     * product from more than one vendor since this migration was applied.
     */
    public function down(): void
    {
        Schema::table('wishlists', function (Blueprint $table) {
            $table->unique(['user_id', 'product_id']);
            $table->unique(['session_id', 'product_id']);
        });
    }
};
