<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * i18n Phase 01 justification: the display locale is an ATTRIBUTE of
     * the existing user (authenticated persistence for the
     * users.locale > cookie > en resolution order), not an entity — so no
     * new table is created. The tenants table is deliberately untouched: a
     * tenant has no language of its own; each owner/guest resolves their
     * own. Nullable string(5): NULL = unset (cookie/default applies);
     * values are validated app-side (in:en,tr) on the single writer
     * (LocaleController@update), so no DB CHECK is added.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('locale', 5)->nullable()->after('remember_token');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('locale');
        });
    }
};
