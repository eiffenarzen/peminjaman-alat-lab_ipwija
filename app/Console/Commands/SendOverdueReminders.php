<?php

namespace App\Console\Commands;

use App\Models\Borrowing;
use App\Services\N8nWebhookService;
use Illuminate\Console\Command;

class SendOverdueReminders extends Command
{
    protected $signature = 'lms:send-overdue-reminders';

    protected $description = 'Send overdue reminders to n8n webhook';

    public function handle(N8nWebhookService $webhook): int
    {
        $overdueBorrowings = Borrowing::with(['mahasiswa', 'items.tool'])
            ->where('status', 'Dipinjam')
            ->where('is_walkin', false)
            ->whereDate('tgl_rencana_kembali', '<', now()->toDateString())
            ->get();

        if ($overdueBorrowings->isEmpty()) {
            $this->info('No overdue borrowings found.');
            return self::SUCCESS;
        }

        if (!config('services.n8n.webhook_url')) {
            $this->error('N8N webhook URL is not configured in services.n8n.webhook_url');
            return self::FAILURE;
        }

        $count = 0;
        foreach ($overdueBorrowings as $borrowing) {
            $webhook->sendBorrowingEvent('borrowing.late', $borrowing);
            $count++;
        }

        $this->info("Sent reminders for $count overdue borrowings.");
        return self::SUCCESS;
    }
}
