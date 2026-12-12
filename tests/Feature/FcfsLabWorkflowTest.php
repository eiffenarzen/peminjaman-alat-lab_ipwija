<?php

namespace Tests\Feature;

use App\Models\Borrowing;
use App\Models\Tool;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FcfsLabWorkflowTest extends TestCase
{
    use DatabaseTransactions;

    private function makeUser(string $role, ?string $managedLab = null, string $suffix = ''): User
    {
        $tag = uniqid($suffix);
        return User::create([
            'nama_lengkap' => ucfirst($role) . ' Test ' . $tag,
            'nim' => $role === 'admin' ? null : 'NIM' . substr($tag, -8),
            'email' => $role . '.' . $tag . '@test.ipwija.ac.id',
            'no_whatsapp' => '08123456789',
            'password' => 'password',
            'role' => $role,
            'managed_lab' => $managedLab,
            'program_studi' => $role === 'admin' ? null : 'Informatika',
            'is_active' => true,
        ]);
    }

    public function test_dosen_can_access_dashboard_and_catalog_without_redirect_loop(): void
    {
        $dosen = $this->makeUser('dosen');

        $this->actingAs($dosen)
            ->get(route('mahasiswa.dashboard'))
            ->assertOk()
            ->assertSee('Masuk sebagai Dosen');

        $this->actingAs($dosen)
            ->get(route('mahasiswa.catalog.index'))
            ->assertOk();
    }

    public function test_admin_lab_isolation_blocks_cross_lab_access(): void
    {
        $adminKomp = User::where('email', 'admin.komputer@ipwija.ac.id')->firstOrFail();
        $adminKeb = User::where('email', 'admin.kebidanan@ipwija.ac.id')->firstOrFail();
        $superAdmin = User::where('email', 'admin@ipwija.ac.id')->firstOrFail();

        $toolKeb = Tool::where('lokasi', Tool::LAB_KEBIDANAN)->firstOrFail();
        $mhs = $this->makeUser('mahasiswa');

        $borrowing = Borrowing::create([
            'mahasiswa_id' => $mhs->id,
            'ruang_lab' => Tool::LAB_KEBIDANAN,
            'tgl_pengajuan' => now(),
            'tgl_rencana_pinjam' => now()->addDay()->toDateString(),
            'tgl_rencana_kembali' => now()->addDay()->toDateString(),
            'jam_mulai' => '09:00',
            'jam_selesai' => '11:00',
            'keperluan' => 'Praktik kebidanan',
            'jenis_praktik' => Borrowing::PRAKTIK_MANDIRI,
            'status' => 'Menunggu Persetujuan',
        ]);

        // Admin Komputer cannot access Kebidanan borrowing, tool, or user management
        $this->actingAs($adminKomp)->get(route('admin.borrowings.show', $borrowing))->assertForbidden();
        $this->actingAs($adminKomp)->get(route('admin.tools.edit', $toolKeb))->assertForbidden();
        $this->actingAs($adminKomp)->get(route('admin.users.index'))->assertForbidden();

        // Admin Kebidanan & Super Admin can access Kebidanan borrowing
        $this->actingAs($adminKeb)->get(route('admin.borrowings.show', $borrowing))->assertOk();
        $this->actingAs($superAdmin)->get(route('admin.borrowings.show', $borrowing))->assertOk();
        $this->actingAs($superAdmin)->get(route('admin.users.index'))->assertOk();
    }

    public function test_same_day_single_lab_slot_check_and_no_early_stock_deduction(): void
    {
        Http::fake();
        config(['services.n8n.webhook_url' => 'http://localhost:5678/webhook/test']);

        // Isolate test from any pre-existing live bookings (rolled back by DatabaseTransactions)
        Borrowing::whereIn('status', Borrowing::ACTIVE_STATUSES)->update(['status' => 'Dibatalkan']);

        $mhs1 = $this->makeUser('mahasiswa', null, 'm1');
        $mhs2 = $this->makeUser('mahasiswa', null, 'm2');
        $toolKomp = Tool::where('lokasi', Tool::LAB_KOMPUTER)->where('stok_total', '>=', 4)->firstOrFail();
        $toolKeb = Tool::where('lokasi', Tool::LAB_KEBIDANAN)->firstOrFail();
        $tomorrow = now()->addDay()->toDateString();
        $initialPhysicalStock = $toolKomp->stok_tersedia;

        // Mixing labs in 1 request is rejected
        $this->actingAs($mhs1)->post(route('mahasiswa.borrowings.store'), [
            'ruang_lab' => Tool::LAB_KOMPUTER,
            'tgl_rencana_pinjam' => $tomorrow,
            'jam_mulai' => '09:00',
            'jam_selesai' => '11:00',
            'jenis_praktik' => Borrowing::PRAKTIK_MANDIRI,
            'keperluan' => 'Campur lab',
            'items' => [
                ['tool_id' => $toolKomp->id, 'jumlah_unit' => 1],
                ['tool_id' => $toolKeb->id, 'jumlah_unit' => 1],
            ],
        ])->assertSessionHas('error');

        // Outside operational hours (22:00) rejected
        $this->actingAs($mhs1)->post(route('mahasiswa.borrowings.store'), [
            'ruang_lab' => Tool::LAB_KOMPUTER,
            'tgl_rencana_pinjam' => $tomorrow,
            'jam_mulai' => '20:00',
            'jam_selesai' => '22:00',
            'jenis_praktik' => Borrowing::PRAKTIK_MANDIRI,
            'keperluan' => 'Malam',
            'items' => [['tool_id' => $toolKomp->id, 'jumlah_unit' => 1]],
        ])->assertSessionHasErrors(['jam_selesai']);

        // Valid booking for tomorrow 09:00-11:00 (2 units) - simulates HTML form sending empty mata_kuliah & dosen_pengampu
        $this->actingAs($mhs1)->post(route('mahasiswa.borrowings.store'), [
            'ruang_lab' => Tool::LAB_KOMPUTER,
            'tgl_rencana_pinjam' => $tomorrow,
            'jam_mulai' => '09:00',
            'jam_selesai' => '11:00',
            'jenis_praktik' => Borrowing::PRAKTIK_MANDIRI,
            'mata_kuliah' => '',
            'dosen_pengampu' => '',
            'keperluan' => 'Praktik mandiri',
            'items' => [['tool_id' => $toolKomp->id, 'jumlah_unit' => 2]],
        ])->assertRedirect(route('mahasiswa.borrowings.index'));

        // Physical stock today must NOT be deducted by a future/pending booking
        $this->assertEquals($initialPhysicalStock, $toolKomp->fresh()->stok_tersedia);

        // Slot check at overlapping time (10:00-12:00) shows overlap & remaining quota
        $this->actingAs($mhs2)->getJson(route('mahasiswa.catalog.checkSlot', [
            'ruang_lab' => Tool::LAB_KOMPUTER,
            'tgl_rencana_pinjam' => $tomorrow,
            'jam_mulai' => '10:00',
            'jam_selesai' => '12:00',
            'tool_ids' => [$toolKomp->id],
        ]))->assertOk()
           ->assertJsonPath("tool_availability.{$toolKomp->id}.has_overlap", true)
           ->assertJsonPath("tool_availability.{$toolKomp->id}.booked_qty", 2)
           ->assertJsonPath("tool_availability.{$toolKomp->id}.remaining", $toolKomp->stok_total - 2);

        // Slot check at non-overlapping time (13:00-15:00) shows NO overlap
        $this->actingAs($mhs2)->getJson(route('mahasiswa.catalog.checkSlot', [
            'ruang_lab' => Tool::LAB_KOMPUTER,
            'tgl_rencana_pinjam' => $tomorrow,
            'jam_mulai' => '13:00',
            'jam_selesai' => '15:00',
            'tool_ids' => [$toolKomp->id],
        ]))->assertOk()
           ->assertJsonPath("tool_availability.{$toolKomp->id}.has_overlap", false)
           ->assertJsonCount(0, 'pending_conflicts');
    }

    public function test_strict_fcfs_per_lab_opsi1_lock_override_and_walkin(): void
    {
        Http::fake();
        config(['services.n8n.webhook_url' => 'http://localhost:5678/webhook/test']);

        // Isolate test queue from any pre-existing live bookings (rolled back by DatabaseTransactions)
        Borrowing::whereIn('status', Borrowing::ACTIVE_STATUSES)->update(['status' => 'Dibatalkan']);

        $adminKomp = User::where('email', 'admin.komputer@ipwija.ac.id')->firstOrFail();
        $adminKeb = User::where('email', 'admin.kebidanan@ipwija.ac.id')->firstOrFail();
        $mhs1 = $this->makeUser('mahasiswa', null, 'f1');
        $mhs2 = $this->makeUser('mahasiswa', null, 'f2');
        $komting = $this->makeUser('mahasiswa', null, 'k1');
        $mhsKeb = $this->makeUser('mahasiswa', null, 'kb');

        $toolKomp = Tool::where('lokasi', Tool::LAB_KOMPUTER)->where('stok_total', '>=', 2)->firstOrFail();
        $toolKeb = Tool::where('lokasi', Tool::LAB_KEBIDANAN)->firstOrFail();
        $tomorrow = now()->addDay()->toDateString();

        // 1. Mhs1 submits earlier (09:00-11:00, Praktik Mandiri)
        $this->actingAs($mhs1)->post(route('mahasiswa.borrowings.store'), [
            'ruang_lab' => Tool::LAB_KOMPUTER,
            'tgl_rencana_pinjam' => $tomorrow,
            'jam_mulai' => '09:00',
            'jam_selesai' => '11:00',
            'jenis_praktik' => Borrowing::PRAKTIK_MANDIRI,
            'keperluan' => 'Mandiri 1',
            'items' => [['tool_id' => $toolKomp->id, 'jumlah_unit' => 1]],
        ]);
        $b1 = Borrowing::where('mahasiswa_id', $mhs1->id)->firstOrFail();
        $b1->update(['tgl_pengajuan' => now()->subMinutes(10)]);

        // 2. Mhs2 submits later (10:00-12:00, Praktik Mandiri)
        $this->actingAs($mhs2)->post(route('mahasiswa.borrowings.store'), [
            'ruang_lab' => Tool::LAB_KOMPUTER,
            'tgl_rencana_pinjam' => $tomorrow,
            'jam_mulai' => '10:00',
            'jam_selesai' => '12:00',
            'jenis_praktik' => Borrowing::PRAKTIK_MANDIRI,
            'keperluan' => 'Mandiri 2',
            'items' => [['tool_id' => $toolKomp->id, 'jumlah_unit' => 1]],
        ]);
        $b2 = Borrowing::where('mahasiswa_id', $mhs2->id)->firstOrFail();

        // 3. Kebidanan queue is independent
        $this->actingAs($mhsKeb)->post(route('mahasiswa.borrowings.store'), [
            'ruang_lab' => Tool::LAB_KEBIDANAN,
            'tgl_rencana_pinjam' => $tomorrow,
            'jam_mulai' => '09:00',
            'jam_selesai' => '11:00',
            'jenis_praktik' => Borrowing::PRAKTIK_MANDIRI,
            'keperluan' => 'Kebidanan',
            'items' => [['tool_id' => $toolKeb->id, 'jumlah_unit' => 1]],
        ]);
        $bKeb = Borrowing::where('mahasiswa_id', $mhsKeb->id)->firstOrFail();

        // Strict FCFS: Admin Komputer CANNOT approve or reject b2 while b1 is pending
        $this->actingAs($adminKomp)->post(route('admin.borrowings.approve', $b2))->assertSessionHas('error');
        $this->actingAs($adminKomp)->post(route('admin.borrowings.reject', $b2), ['catatan_admin' => 'Test'])->assertSessionHas('error');
        $this->assertEquals('Menunggu Persetujuan', $b2->fresh()->status);

        // Strict FCFS: Walk-in in Lab Komputer is BLOCKED while b1 is pending
        $this->actingAs($adminKomp)->post(route('admin.borrowings.walkin.store'), [
            'ruang_lab' => Tool::LAB_KOMPUTER,
            'borrower_mode' => 'guest',
            'walkin_role' => 'mahasiswa',
            'walkin_nim' => '2023999',
            'walkin_nama' => 'Walkin Student',
            'walkin_prodi' => 'Informatika',
            'jam_mulai' => '14:00',
            'jam_selesai' => '16:00',
            'jenis_praktik' => Borrowing::PRAKTIK_MANDIRI,
            'keperluan' => 'Walkin',
            'items' => [['tool_id' => $toolKomp->id, 'jumlah_unit' => 1]],
        ])->assertSessionHas('error');

        // Independent Lab Kebidanan CAN approve its own queue #1
        $this->actingAs($adminKeb)->post(route('admin.borrowings.approve', $bKeb))->assertSessionHas('success');
        $this->assertEquals('Disetujui', $bKeb->fresh()->status);

        // Admin Komputer approves b1 (now b1 occupies 09:00-11:00 in Lab Komputer per Opsi 1)
        $this->actingAs($adminKomp)->post(route('admin.borrowings.approve', $b1))->assertSessionHas('success');
        $this->assertEquals('Disetujui', $b1->fresh()->status);

        // Now b2 is head of queue, but overlaps b1 (10:00-12:00 vs 09:00-11:00), so Opsi 1 blocks approving b2
        $this->actingAs($adminKomp)->post(route('admin.borrowings.approve', $b2))->assertSessionHas('error');
        $this->actingAs($adminKomp)->post(route('admin.borrowings.reject', $b2), ['catatan_admin' => 'Slot terisi'])->assertSessionHas('success');
        $this->assertEquals('Ditolak', $b2->fresh()->status);

        // Komting (Mahasiswa representative) submits Praktikum Mata Kuliah at 09:00-11:00
        $this->actingAs($komting)->post(route('mahasiswa.borrowings.store'), [
            'ruang_lab' => Tool::LAB_KOMPUTER,
            'tgl_rencana_pinjam' => $tomorrow,
            'jam_mulai' => '09:00',
            'jam_selesai' => '11:00',
            'jenis_praktik' => Borrowing::PRAKTIK_MATKUL,
            'mata_kuliah' => 'Pemrograman Web',
            'dosen_pengampu' => 'Pak Budi',
            'keperluan' => 'Praktikum kelas 6A',
            'items' => [['tool_id' => $toolKomp->id, 'jumlah_unit' => 1]],
        ])->assertRedirect(route('mahasiswa.borrowings.index'));
        $bMatkul = Borrowing::where('mahasiswa_id', $komting->id)->firstOrFail();

        // Admin cannot approve bMatkul until b1 (Praktik Mandiri) is overridden
        $this->actingAs($adminKomp)->post(route('admin.borrowings.approve', $bMatkul))->assertSessionHas('error');

        // Admin overrides b1 for class priority -> status Dibatalkan & webhook fired
        $this->actingAs($adminKomp)->post(route('admin.borrowings.override', $b1), [
            'catatan_admin' => 'Dipakai kelas Pemrograman Web',
        ])->assertSessionHas('success');
        $this->assertEquals('Dibatalkan', $b1->fresh()->status);
        Http::assertSent(fn ($req) => ($req['event'] ?? null) === 'borrowing.overridden' && $req['borrowing_id'] === $b1->id);

        // Now bMatkul can be approved!
        $this->actingAs($adminKomp)->post(route('admin.borrowings.approve', $bMatkul))->assertSessionHas('success');
        $this->assertEquals('Disetujui', $bMatkul->fresh()->status);

        // Komting cancels their approved request -> status Dibatalkan & webhook fired
        $this->actingAs($komting)->post(route('mahasiswa.borrowings.cancel', $bMatkul))->assertSessionHas('success');
        $this->assertEquals('Dibatalkan', $bMatkul->fresh()->status);
        Http::assertSent(fn ($req) => ($req['event'] ?? null) === 'borrowing.cancelled' && $req['borrowing_id'] === $bMatkul->id);

        // Now Lab Komputer FCFS queue is empty -> Walk-in succeeds WITHOUT sending any webhook!
        Http::fake(); // reset recorded requests
        $stockBeforeWalkin = $toolKomp->fresh()->stok_tersedia;
        $this->actingAs($adminKomp)->post(route('admin.borrowings.walkin.store'), [
            'ruang_lab' => Tool::LAB_KOMPUTER,
            'borrower_mode' => 'guest',
            'walkin_role' => 'mahasiswa',
            'walkin_nim' => '2023999',
            'walkin_nama' => 'Walkin Student',
            'walkin_prodi' => 'Informatika',
            'jam_mulai' => '14:00',
            'jam_selesai' => '16:00',
            'jenis_praktik' => Borrowing::PRAKTIK_MANDIRI,
            'keperluan' => 'Walkin praktik langsung',
            'items' => [['tool_id' => $toolKomp->id, 'jumlah_unit' => 1]],
        ])->assertSessionHas('success');

        Http::assertNothingSent();
        $walkin = Borrowing::where('is_walkin', true)->latest('id')->firstOrFail();
        $this->assertEquals('Dipinjam', $walkin->status);
        $this->assertNull($walkin->mahasiswa_id);
        $this->assertEquals($stockBeforeWalkin - 1, $toolKomp->fresh()->stok_tersedia);

        // Admin processes return of walk-in -> physical stock restored
        $walkinItem = $walkin->items->firstOrFail();
        $this->actingAs($adminKomp)->post(route('admin.borrowings.processReturn', $walkin), [
            'kondisi' => [$walkinItem->id => ['Baik' => 1]],
        ])->assertSessionHas('success');
        $this->assertEquals('Dikembalikan', $walkin->fresh()->status);
        $this->assertEquals($stockBeforeWalkin, $toolKomp->fresh()->stok_tersedia);
    }

    public function test_key_admin_and_borrower_pages_render_cleanly(): void
    {
        $adminKomp = User::where('email', 'admin.komputer@ipwija.ac.id')->firstOrFail();
        $superAdmin = User::where('email', 'admin@ipwija.ac.id')->firstOrFail();
        $mhs = $this->makeUser('mahasiswa');
        $toolKomp = Tool::where('lokasi', Tool::LAB_KOMPUTER)->firstOrFail();

        $borrowing = Borrowing::create([
            'mahasiswa_id' => $mhs->id,
            'ruang_lab' => Tool::LAB_KOMPUTER,
            'tgl_pengajuan' => now(),
            'tgl_rencana_pinjam' => now()->addDay()->toDateString(),
            'tgl_rencana_kembali' => now()->addDay()->toDateString(),
            'jam_mulai' => '09:00',
            'jam_selesai' => '11:00',
            'keperluan' => 'Test render detail',
            'jenis_praktik' => Borrowing::PRAKTIK_MANDIRI,
            'status' => 'Menunggu Persetujuan',
        ]);
        $borrowing->items()->create(['tool_id' => $toolKomp->id, 'jumlah_unit' => 1]);

        $this->actingAs($adminKomp)->get(route('admin.dashboard'))->assertOk();
        $this->actingAs($adminKomp)->get(route('admin.borrowings.index'))->assertOk();
        $this->actingAs($adminKomp)->get(route('admin.borrowings.show', $borrowing))->assertOk();
        $this->actingAs($adminKomp)->get(route('admin.borrowings.walkin.create'))->assertOk();
        $this->actingAs($adminKomp)->get(route('admin.tools.create'))->assertOk();
        $this->actingAs($adminKomp)->get(route('admin.reports.index'))->assertOk();
        $this->actingAs($superAdmin)->get(route('admin.dashboard'))->assertOk();
        $this->actingAs($mhs)->get(route('mahasiswa.dashboard'))->assertOk();
        $this->actingAs($mhs)->get(route('mahasiswa.catalog.index'))->assertOk();
        $this->actingAs($mhs)->get(route('mahasiswa.borrowings.index'))->assertOk();
        $this->actingAs($mhs)->get(route('mahasiswa.borrowings.show', $borrowing))->assertOk();
    }
}
