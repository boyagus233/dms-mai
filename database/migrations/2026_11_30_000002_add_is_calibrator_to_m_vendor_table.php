<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('m_vendor', function (Blueprint $table) {
            $table->boolean('is_calibrator')->default(false)->after('is_customer')->comment('Penanda vendor laboratorium kalibrasi eksternal');
            $table->index('is_calibrator');
        });

        // Tandai 10 vendor kalibrator resmi sesuai daftar MAI
        $calibratorCodes = [
            'T070036', // PT GLOBAL INSTRUMENT SERVICES
            'T025701', // PT. Kawan Lama Sejahtera
            'T062601', // PT. Sentral Tehnologi Management
            'T061899', // PT. KRAKATAU STEEL (PERSERO) TBK
            'T069999', // PT KAWAN LAMA SOLUSI
            'T067801', // PT. QES Indonesia
            'T022101', // PT. Mitutoyo Indonesia
            'T020701', // PT. Cairnhill Serviech Inti
            'T037901', // PT. Dynatech International
            'T039901', // PT. Yuasa Shoji Indonesia
        ];

        DB::table('m_vendor')
            ->whereIn('code', $calibratorCodes)
            ->update([
                'is_calibrator' => true,
                'updated_at'    => now(),
            ]);
    }

    public function down(): void
    {
        Schema::table('m_vendor', function (Blueprint $table) {
            $table->dropIndex(['is_calibrator']);
            $table->dropColumn('is_calibrator');
        });
    }
};
