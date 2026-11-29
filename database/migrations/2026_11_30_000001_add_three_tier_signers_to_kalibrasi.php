<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('m_kalibrasi_reviewers', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('step_order')->unique()->comment('2 = Checker, 3 = Approver');
            $table->string('role_key', 30)->unique();
            $table->string('role_label', 120);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::table('t_kalibrasi', function (Blueprint $table) {
            $table->foreignId('checker_id')->nullable()->after('technician_id')->constrained('users')->nullOnDelete()->comment('Checker tahap 2 (mis. Pak Didik)');
            $table->unsignedTinyInteger('current_step')->default(1)->after('status')->comment('1 = Pembuat, 2 = Checker, 3 = Approver, 0 = Selesai/Ditolak');
            $table->timestamp('checked_at')->nullable()->after('rejection_note');
        });

        Schema::create('t_kalibrasi_signers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kalibrasi_id')->constrained('t_kalibrasi')->onDelete('cascade');
            $table->unsignedTinyInteger('step')->comment('1 = Pembuat, 2 = Checker, 3 = Approver');
            $table->string('slot', 30);
            $table->string('slot_label', 120);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('signer_name', 150);
            $table->string('signer_position', 150)->nullable();
            $table->string('signer_nik', 50)->nullable();
            $table->enum('status', ['WAITING', 'PENDING', 'SIGNED', 'REJECTED'])->default('WAITING');
            $table->enum('stamp_type', ['PAD', 'IMAGE', 'QR'])->nullable();
            $table->string('stamp_path', 255)->nullable();
            $table->timestamp('signed_at')->nullable();
            $table->text('note')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->timestamps();

            $table->unique(['kalibrasi_id', 'step']);
            $table->index(['user_id', 'status']);
        });

        // Seed default reviewers: Tier 2 = Pak Didik, Tier 3 = Bu Rona
        $checker = DB::table('users')
            ->where('is_active', 1)
            ->where(function ($q) {
                $q->where('user_name', '130011')
                  ->orWhere('name', 'LIKE', '%Didik%');
            })
            ->first();

        $approver = DB::table('users')
            ->where('is_active', 1)
            ->where(function ($q) {
                $q->where('user_name', '240036')
                  ->orWhere('name', 'LIKE', '%Rona%');
            })
            ->first();

        $now = now();
        DB::table('m_kalibrasi_reviewers')->insert([
            [
                'step_order' => 2,
                'role_key'   => 'checker',
                'role_label' => 'Diperiksa Oleh (Checker)',
                'user_id'    => $checker?->id,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'step_order' => 3,
                'role_key'   => 'approver',
                'role_label' => 'Disetujui Oleh (Approver)',
                'user_id'    => $approver?->id,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('t_kalibrasi_signers');

        Schema::table('t_kalibrasi', function (Blueprint $table) {
            $table->dropForeign(['checker_id']);
            $table->dropColumn(['checker_id', 'current_step', 'checked_at']);
        });

        Schema::dropIfExists('m_kalibrasi_reviewers');
    }
};
