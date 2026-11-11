<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up()
    {
        Schema::table('marches', function (Blueprint $table) {
            if (!Schema::hasColumn('marches', 'appliquer_tva')) {
                $table->boolean('appliquer_tva')->default(false)->after('type');
            }
            if (!Schema::hasColumn('marches', 'montant_ht')) {
                $table->decimal('montant_ht', 15, 2)->default(0)->after('appliquer_tva');
            }
            if (!Schema::hasColumn('marches', 'montant_tva')) {
                $table->decimal('montant_tva', 15, 2)->default(0)->after('montant_ht');
            }
        });

        // Initialize montant_ht with montant for existing records
        DB::table('marches')->where('montant_ht', 0)->update([
            'montant_ht' => DB::raw('montant'),
        ]);
    }

    public function down()
    {
        Schema::table('marches', function (Blueprint $table) {
            $columns = [];
            foreach (['appliquer_tva', 'montant_ht', 'montant_tva'] as $col) {
                if (Schema::hasColumn('marches', $col)) {
                    $columns[] = $col;
                }
            }
            if (!empty($columns)) {
                $table->dropColumn($columns);
            }
        });
    }
};
