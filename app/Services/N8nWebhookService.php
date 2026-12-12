<?php

namespace App\Services;

use App\Models\Borrowing;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class N8nWebhookService
{
    /**
     * Fire a borrowing notification event to n8n webhook.
     */
    public function sendBorrowingEvent(string $event, Borrowing $borrowing): void
    {
        if ($borrowing->is_walkin) {
            return;
        }

        $webhookUrl = config('services.n8n.webhook_url');
        if (!$webhookUrl) {
            return;
        }

        $borrowing->loadMissing(['mahasiswa', 'items.tool']);

        $email = $borrowing->borrowerEmail();
        $whatsapp = $borrowing->borrowerWhatsapp();
        if ($email === '' && $whatsapp === '') {
            return;
        }

        try {
            $toolNames = $borrowing->items->pluck('tool.nama_alat')->implode(', ');
            $isReturned = ($event === 'borrowing.returned');

            $itemsDetailString = $borrowing->items->map(function ($item) {
                $detail = "- {$item->tool->nama_alat} ({$item->jumlah_unit} unit)";
                if ($item->kondisi_saat_kembali) {
                    $detail .= "\n  Kondisi: {$item->kondisi_saat_kembali}";
                    if ($item->kondisi_detail) {
                        $kd = json_decode($item->kondisi_detail, true);
                        if (is_array($kd)) {
                            $kdStr = [];
                            foreach ($kd as $k => $v) {
                                $kdStr[] = "$v $k";
                            }
                            $detail .= ' (' . implode(', ', $kdStr) . ')';
                        }
                    }
                }
                return $detail;
            })->implode("\n");

            $itemsHtmlTable = '<table style="width: 100%; border-collapse: collapse; margin: 15px 0; border: 1px solid #e2e8f0; font-family: sans-serif;">';
            $itemsHtmlTable .= '<thead><tr>';
            $itemsHtmlTable .= '<th style="background-color: #eff6ff; color: #1e40af; padding: 10px; text-align: left; border: 1px solid #bfdbfe; font-size: 13px;">Nama Alat</th>';
            $itemsHtmlTable .= '<th style="background-color: #eff6ff; color: #1e40af; padding: 10px; text-align: center; border: 1px solid #bfdbfe; font-size: 13px;">Unit</th>';
            if ($isReturned) {
                $itemsHtmlTable .= '<th style="background-color: #eff6ff; color: #1e40af; padding: 10px; text-align: left; border: 1px solid #bfdbfe; font-size: 13px;">Kondisi</th>';
            }
            $itemsHtmlTable .= '</tr></thead><tbody>';

            foreach ($borrowing->items as $item) {
                $itemsHtmlTable .= '<tr>';
                $itemsHtmlTable .= '<td style="padding: 10px; border: 1px solid #e2e8f0; font-size: 13px;">' . e($item->tool->nama_alat) . '</td>';
                $itemsHtmlTable .= '<td style="padding: 10px; border: 1px solid #e2e8f0; font-size: 13px; text-align: center;">' . $item->jumlah_unit . '</td>';

                if ($isReturned) {
                    $kondisi = e($item->kondisi_saat_kembali ?? '-');
                    if ($item->kondisi_detail) {
                        $kd = json_decode($item->kondisi_detail, true);
                        if (is_array($kd)) {
                            $kdStr = [];
                            foreach ($kd as $k => $v) {
                                $kdStr[] = "$v " . e($k);
                            }
                            $kondisi .= "<br><small style='color:#64748b;'>(" . implode(', ', $kdStr) . ")</small>";
                        }
                    }
                    $itemsHtmlTable .= '<td style="padding: 10px; border: 1px solid #e2e8f0; font-size: 13px;">' . $kondisi . '</td>';
                }
                $itemsHtmlTable .= '</tr>';
            }
            $itemsHtmlTable .= '</tbody></table>';

            $itemsData = $borrowing->items->map(function ($item) {
                return [
                    'tool_name' => $item->tool->nama_alat,
                    'jumlah_unit' => $item->jumlah_unit,
                    'kondisi' => $item->kondisi_saat_kembali,
                    'kondisi_detail' => $item->kondisi_detail ? json_decode($item->kondisi_detail, true) : null,
                ];
            })->toArray();

            Http::timeout(5)->post($webhookUrl, [
                'event' => $event,
                'borrowing_id' => $borrowing->id,
                'student_name' => $borrowing->borrowerName(),
                'student_email' => $email,
                'student_whatsapp' => $whatsapp,
                'ruang_lab' => $borrowing->ruang_lab,
                'jam_praktik' => $borrowing->jamRange(),
                'jenis_praktik' => $borrowing->jenis_praktik,
                'mata_kuliah' => $borrowing->mata_kuliah,
                'dosen_pengampu' => $borrowing->dosen_pengampu,
                'tool_name' => $toolNames,
                'items_detail_string' => $itemsDetailString,
                'items_html_table' => $itemsHtmlTable,
                'items' => $itemsData,
                'borrow_date' => $borrowing->tgl_rencana_pinjam->toDateString(),
                'return_date' => $borrowing->tgl_rencana_kembali->toDateString(),
                'admin_note' => $borrowing->catatan_admin,
                'timestamp' => now()->toISOString(),
            ]);
        } catch (\Throwable $e) {
            Log::warning("N8N Webhook failed ({$event}): " . $e->getMessage());
        }
    }
}
