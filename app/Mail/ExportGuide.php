<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Support\Str;

/** Sent a day after subscribing to somebody who has not converted a file yet: how to get one out of CoinPoker. */
class ExportGuide extends AdminMessage
{
    public const GUIDE_SLUG = 'how-to-export-hand-history-coinpoker';

    public function __construct(User $user)
    {
        $name = Str::of($user->name)->trim()->before(' ')->value() ?: 'there';
        $guide = route('blog.show', self::GUIDE_SLUG);

        parent::__construct(
            heading: 'How to get your hands out of CoinPoker',
            body: <<<TEXT
                Hi {$name},

                You haven't converted a file yet, so here is the step that usually trips people up: CoinPoker doesn't save hand histories on your computer. You have to ask for them.

                1. In the CoinPoker lobby, click the arrow at the top right (next to the wallet) and open PokerIntel.
                2. Go to Game History and pick Cash Games or Tournaments.
                3. Click Download Hands, choose Lifetime or a date range, then Download.
                4. CoinPoker emails you a link within a few minutes (check spam). Save the file, and extract it if it comes compressed.
                5. Upload it to the converter and import the result into your tracker.

                The full guide is here: {$guide}

                If a file doesn't convert, just reply to this email and tell us what happened.
                TEXT,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.admin-message',
            text: 'emails.admin-message-text',
            with: ['paragraphs' => $this->paragraphs(), 'buttonUrl' => route('convert.create'), 'buttonLabel' => 'Open the converter'],
        );
    }
}
