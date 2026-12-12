<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('managed_lab', 100)->nullable()->after('role');
        });

        // Allow walk-in borrowings without requiring a registered user account
        Schema::table('borrowings', function (Blueprint $table) {
            $table->dropForeign(['mahasiswa_id']);
        });

        Schema::table('borrowings', function (Blueprint $table) {
            $table->unsignedBigInteger('mahasiswa_id')->nullable()->change();
            $table->foreign('mahasiswa_id')->references('id')->on('users')->restrictOnDelete();

            $table->string('ruang_lab', 100)->default('Lab Komputer & Robotik')->after('mahasiswa_id');
            $table->time('jam_mulai')->nullable()->after('tgl_rencana_kembali');
            $table->time('jam_selesai')->nullable()->after('jam_mulai');
            $table->string('jenis_praktik', 50)->default('Praktik Mandiri')->after('keperluan');
            $table->string('mata_kuliah', 150)->nullable()->after('jenis_praktik');
            $table->string('dosen_pengampu', 150)->nullable()->after('mata_kuliah');

            $table->boolean('is_walkin')->default(false)->after('dosen_pengampu');
            $table->string('walkin_nama', 100)->nullable()->after('is_walkin');
            $table->string('walkin_nim', 30)->nullable()->after('walkin_nama');
            $table->string('walkin_prodi', 100)->nullable()->after('walkin_nim');
            $table->string('walkin_role', 20)->nullable()->after('walkin_prodi');

            $table->index(['ruang_lab', 'status', 'tgl_pengajuan'], 'borrowings_fcfs_idx');
            $table->index(['ruang_lab', 'tgl_rencana_pinjam', 'status'], 'borrowings_slot_idx');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE borrowings MODIFY COLUMN status ENUM('Menunggu Persetujuan', 'Disetujui', 'Ditolak', 'Dipinjam', 'Dikembalikan', 'Dibatalkan') DEFAULT 'Menunggu Persetujuan'");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE borrowings MODIFY COLUMN status ENUM('Menunggu Persetujuan', 'Disetujui', 'Ditolak', 'Dipinjam', 'Dikembalikan') DEFAULT 'Menunggu Persetujuan'");
        }

        Schema::table('borrowings', function (Blueprint $table) {
            $table->dropIndex('borrowings_fcfs_idx');
            $table->dropIndex('borrowings_slot_idx');
            $table->dropColumn([
                'ruang_lab',
                'jam_mulai',
                'jam_selesai',
                'jenis_praktik',
                'mata_kuliah',
                'dosen_pengampu',
                'is_walkin',
                'walkin_nama',
                'walkin_nim',
                'walkin_prodi',
                'walkin_role',
            ]);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('managed_lab');
        });
    }
};
