<?php

use Database\Seeders\ButuanHospitals;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * DEC-031: databases seeded before now hold the fake DEC-010 sample hospitals. Each sample row becomes a
     * real Butuan place in place (same id, so requests and donations keep their hospital), and the other
     * real places are added. A database without the samples (a new one, or tests) is left alone: the
     * seeder adds the real list there. Places an admin already added under the same name are not doubled.
     */
    public function up(): void
    {
        $samples = DB::table('hospitals')->whereIn('name', array_keys(ButuanHospitals::REPLACES))->pluck('id', 'name');
        if ($samples->isEmpty()) {
            return;
        }

        foreach ($samples as $sampleName => $id) {
            $real = ButuanHospitals::named(ButuanHospitals::REPLACES[$sampleName]);
            if (DB::table('hospitals')->where('name', $real['name'])->exists()) {
                continue; // an admin already added it; keep the sample row rather than break its requests
            }
            DB::table('hospitals')->where('id', $id)->update($real + ['updated_at' => now()]);
        }

        foreach (ButuanHospitals::ALL as $hospital) {
            if (! DB::table('hospitals')->where('name', $hospital['name'])->exists()) {
                DB::table('hospitals')->insert($hospital + ['city' => 'Butuan City', 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        // Data change only: the real places stay. Put sample names back by hand if ever needed.
    }
};
