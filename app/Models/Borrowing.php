<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Borrowing extends Model
{
    public const ACTIVE_STATUSES = ['Menunggu Persetujuan', 'Disetujui', 'Dipinjam'];
    public const CONFIRMED_STATUSES = ['Disetujui', 'Dipinjam'];
    public const PRAKTIK_MANDIRI = 'Praktik Mandiri';
    public const PRAKTIK_MATKUL = 'Praktikum Mata Kuliah';

    public const OPEN_TIME = '08:00';
    public const CLOSE_TIME = '21:30';

    protected $fillable = [
        'mahasiswa_id',
        'ruang_lab',
        'tgl_pengajuan',
        'tgl_rencana_pinjam',
        'tgl_rencana_kembali',
        'jam_mulai',
        'jam_selesai',
        'keperluan',
        'jenis_praktik',
        'mata_kuliah',
        'dosen_pengampu',
        'is_walkin',
        'walkin_nama',
        'walkin_nim',
        'walkin_prodi',
        'walkin_role',
        'status',
        'diproses_oleh',
        'catatan_admin',
    ];

    protected function casts(): array
    {
        return [
            'tgl_pengajuan' => 'datetime',
            'tgl_rencana_pinjam' => 'date',
            'tgl_rencana_kembali' => 'date',
            'is_walkin' => 'boolean',
        ];
    }

    public function mahasiswa()
    {
        return $this->belongsTo(User::class, 'mahasiswa_id');
    }

    public function admin()
    {
        return $this->belongsTo(User::class, 'diproses_oleh');
    }

    public function items()
    {
        return $this->hasMany(BorrowingItem::class);
    }

    public function borrowerName(): string
    {
        return $this->mahasiswa?->nama_lengkap ?? $this->walkin_nama ?? '-';
    }

    public function borrowerNim(): string
    {
        return $this->mahasiswa?->nim ?? $this->walkin_nim ?? '-';
    }

    public function borrowerProdi(): string
    {
        return $this->mahasiswa?->program_studi ?? $this->walkin_prodi ?? '-';
    }

    public function borrowerRole(): string
    {
        return $this->mahasiswa?->role ?? $this->walkin_role ?? 'mahasiswa';
    }

    public function borrowerEmail(): string
    {
        return $this->mahasiswa?->email ?? '';
    }

    public function borrowerWhatsapp(): string
    {
        return $this->mahasiswa?->no_whatsapp ?? '';
    }

    public function jamRange(): string
    {
        if (!$this->jam_mulai || !$this->jam_selesai) {
            return '08:00 - 21:30';
        }

        return substr($this->jam_mulai, 0, 5) . ' - ' . substr($this->jam_selesai, 0, 5);
    }

    public function isPraktikumMatkul(): bool
    {
        return $this->jenis_praktik === self::PRAKTIK_MATKUL;
    }

    public function isOverdue(): bool
    {
        return $this->status === 'Dipinjam' && $this->tgl_rencana_kembali->lt(now()->startOfDay());
    }

    public function isPastEndTime(): bool
    {
        if ($this->status !== 'Dipinjam') {
            return false;
        }

        if ($this->isOverdue()) {
            return true;
        }

        if ($this->tgl_rencana_kembali->isToday() && $this->jam_selesai) {
            return now()->format('H:i:s') > $this->jam_selesai;
        }

        return false;
    }

    public function scopeStatus($query, $status)
    {
        return $query->where('status', $status);
    }

    public function scopeOverdue($query)
    {
        return $query->where('status', 'Dipinjam')
                     ->where('tgl_rencana_kembali', '<', now()->toDateString());
    }

    public function scopeForLab($query, ?string $lab)
    {
        if (!empty($lab)) {
            $query->where('ruang_lab', $lab);
        }

        return $query;
    }

    /**
     * Find borrowings in the same lab & date whose practice hours overlap [jamMulai, jamSelesai].
     */
    public function scopeOverlappingSlot(
        $query,
        string $ruangLab,
        string $tanggal,
        string $jamMulai,
        string $jamSelesai,
        array $statuses = self::ACTIVE_STATUSES,
        ?int $excludeId = null
    ) {
        $start = strlen($jamMulai) === 5 ? $jamMulai . ':00' : $jamMulai;
        $end = strlen($jamSelesai) === 5 ? $jamSelesai . ':00' : $jamSelesai;

        $query->where('ruang_lab', $ruangLab)
            ->whereDate('tgl_rencana_pinjam', $tanggal)
            ->whereIn('status', $statuses)
            ->where(function ($q) use ($start, $end) {
                $q->whereNull('jam_mulai')
                  ->orWhereNull('jam_selesai')
                  ->orWhere(function ($inner) use ($start, $end) {
                      $inner->where('jam_mulai', '<', $end)
                            ->where('jam_selesai', '>', $start);
                  });
            });

        if ($excludeId !== null) {
            $query->where('id', '!=', $excludeId);
        }

        return $query;
    }

    /**
     * Strict FCFS: get the earliest pending borrowing in the given lab.
     */
    public static function headOfQueue(string $ruangLab): ?self
    {
        return self::where('ruang_lab', $ruangLab)
            ->where('status', 'Menunggu Persetujuan')
            ->orderBy('tgl_pengajuan', 'asc')
            ->orderBy('id', 'asc')
            ->first();
    }

    /**
     * Ordered FCFS queue IDs for a lab (or across all labs).
     */
    public static function queuePositions(?string $ruangLab = null): array
    {
        $pending = self::where('status', 'Menunggu Persetujuan')
            ->when($ruangLab, fn ($q) => $q->where('ruang_lab', $ruangLab))
            ->orderBy('tgl_pengajuan', 'asc')
            ->orderBy('id', 'asc')
            ->get(['id', 'ruang_lab']);

        $positions = [];
        $counters = [];

        foreach ($pending as $row) {
            $counters[$row->ruang_lab] = ($counters[$row->ruang_lab] ?? 0) + 1;
            $positions[$row->id] = $counters[$row->ruang_lab];
        }

        return $positions;
    }
}
