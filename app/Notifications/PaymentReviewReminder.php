<?php

namespace App\Notifications;

use Illuminate\Support\Carbon;

/**
 * A nudge an admin or teacher sends to the people who check payments: "you still have receipts
 * to review". Written in Malay because it goes straight to the reviewers' phones.
 */
class PaymentReviewReminder extends PrsNotification
{
    public function __construct(
        public int $count,
        public float $total,
        public ?Carbon $oldest,
        public string $sender,
        public ?string $note = null,
    ) {}

    public function event(): string
    {
        return 'payment.review_reminder';
    }

    public function title(): string
    {
        return 'Peringatan: bayaran menunggu semakan';
    }

    public function message(): string
    {
        $text = "{$this->count} bayaran (RM ".number_format($this->total, 2).') masih belum disemak.';
        if ($this->oldest) {
            $text .= ' Yang paling lama dihantar '.$this->oldest->locale('ms')->diffForHumans().'.';
        }
        if ($this->note) {
            $text .= ' Nota: '.$this->note;
        }

        return $text.' — '.$this->sender;
    }

    public function url(): ?string
    {
        return route('finance.index', ['status' => 'pending']);
    }

    public function toTelegram(object $notifiable): string
    {
        $first = e(strtok(trim((string) ($notifiable->name ?? '')), ' ') ?: 'kawan');

        return "<b>PERINGATAN SEMAKAN BAYARAN</b>\n"
            ."Hai {$first}, anda masih ada <b>{$this->count} bayaran</b> yang belum disemak"
            .' (jumlah RM '.number_format($this->total, 2).').'."\n"
            .($this->oldest ? 'Yang paling lama dihantar '.e($this->oldest->locale('ms')->diffForHumans()).".\n" : '')
            .($this->note ? "\nNota: ".e($this->note)."\n" : '')
            ."\nTolong semak bila sempat ya. Terima kasih!\n— ".e($this->sender)."\n\n"
            .'<a href="'.e($this->url()).'">Semak bayaran di PRS</a>';
    }
}
