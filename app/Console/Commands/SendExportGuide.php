<?php

namespace App\Console\Commands;

use App\Mail\ExportGuide;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Laravel\Cashier\Subscription;
use Throwable;

class SendExportGuide extends Command
{
    protected $signature = 'emails:export-guide {--dry-run : List who would get it without sending anything}';

    protected $description = 'Email the CoinPoker export guide to subscribers who have not converted a file after a day';

    public function handle(): int
    {
        $name = config('pokerhandsconverter.subscription_name', 'default');

        // Subscribed between one and seven days ago: the upper bound keeps a first run from writing to old accounts.
        $users = Subscription::query()
            ->where('type', $name)
            ->whereBetween('created_at', [now()->subDays(7), now()->subDay()])
            ->with('user')
            ->get()
            ->pluck('user')
            ->filter()
            ->unique('id')
            ->filter(fn (User $user) => ! $user->isAdmin()
                && $user->export_guide_sent_at === null
                && $user->subscribed($name)
                && ! $user->subscription($name)->canceled()
                && ! $user->conversions()->notFailed()->exists());

        foreach ($users as $user) {
            if ($this->option('dry-run')) {
                $this->line("Would email user #{$user->id}");

                continue;
            }

            try {
                Mail::to($user->email)->send(new ExportGuide($user));
                $user->forceFill(['export_guide_sent_at' => now()])->save();
                $this->line("Emailed user #{$user->id}");
            } catch (Throwable $e) {
                // Not marked as sent, so the next hourly run tries again.
                Log::warning("Export guide to user #{$user->id} failed: ".$e->getMessage());
                $this->error("Failed for user #{$user->id}");
            }
        }

        $this->info($users->count().' user(s) matched.');

        return self::SUCCESS;
    }
}
