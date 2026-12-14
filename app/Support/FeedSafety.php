<?php

namespace App\Support;

use App\Models\ContentReport;
use App\Models\User;
use App\Models\UserBlock;
use Illuminate\Database\Eloquent\Builder;

class FeedSafety
{
    public static function apply(Builder $query, ?User $viewer): void
    {
        SafetySchema::ensure();

        $query->whereDoesntHave('channel.user', function ($users) {
            $users->whereNotNull('suspended_at');
        });

        if (! $viewer) {
            return;
        }

        $blocked = UserBlock::query()
            ->where('blocker_id', $viewer->id)
            ->pluck('blocked_id');

        if ($blocked->isNotEmpty()) {
            $query->whereDoesntHave('channel', function ($channels) use ($blocked) {
                $channels->whereIn('user_id', $blocked);
            });
        }

        $reported = ContentReport::query()
            ->where('reporter_id', $viewer->id)
            ->where('target_type', 'video')
            ->pluck('target_id');

        if ($reported->isNotEmpty()) {
            $query->whereNotIn('videos.id', $reported);
        }
    }
}
