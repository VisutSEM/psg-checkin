<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;

class SendTelegramMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;
    public array $backoff = [10, 30, 60, 120];

    public function __construct(public string $chatId, public string $text) {}

    public function handle(): void
    {
        $token = config('attendance.telegram_token');

        Http::timeout(15)
            ->post("https://api.telegram.org/bot{$token}/sendMessage", ['chat_id' => $this->chatId, 'text' => $this->text])
            ->throw();
    }
}
