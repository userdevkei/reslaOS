<?php

namespace App\Jobs;

use App\Models\MarketingActivity;
use App\Models\User;
use App\Services\Crm\MarketingService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** M020: sends a campaign in chunks (re-queues itself until every recipient is processed). */
class SendCampaignMessages implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(public string $activityId, public ?string $userId = null) {}

    public function handle(MarketingService $marketing): void
    {
        $activity = MarketingActivity::find($this->activityId);
        if (! $activity || $activity->status !== 'sending') {
            return;
        }
        if ($marketing->sendChunk($activity, $this->userId ? User::find($this->userId) : null) > 0) {
            self::dispatch($this->activityId, $this->userId)->delay(now()->addSeconds(5));
        }
    }
}
