<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ContentReport;
use App\Models\UserBlock;
use App\Models\Video;
use App\Models\VideoComment;
use App\Support\SafetySchema;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SafetyController extends Controller
{
    public function report(Request $request)
    {
        SafetySchema::ensure();

        $data = $request->validate([
            'target_type' => 'required|in:video,comment,user',
            'target_id' => 'required|integer|min:1',
            'reason' => 'required|string|min:3|max:500',
        ]);

        $reporter = $request->user();
        $ownerId = $this->ownerId($data['target_type'], (int) $data['target_id']);

        if ($ownerId === null) {
            return response()->json(['message' => 'Content not found'], 404);
        }

        if ($ownerId === $reporter->id) {
            return response()->json(['message' => 'You cannot report your own content'], 422);
        }

        ContentReport::query()->create([
            'reporter_id' => $reporter->id,
            'target_type' => $data['target_type'],
            'target_id' => $data['target_id'],
            'reason' => trim($data['reason']),
            'status' => 'open',
        ]);

        return response()->json([
            'message' => 'Report sent. We review reports within 24 hours.',
            'target_type' => $data['target_type'],
            'target_id' => (int) $data['target_id'],
        ]);
    }

    public function block(Request $request)
    {
        SafetySchema::ensure();

        $data = $request->validate([
            'user_id' => 'required_without:video_id|integer|min:1',
            'video_id' => 'required_without:user_id|integer|min:1',
        ]);

        $blocker = $request->user();
        $blockedId = isset($data['user_id'])
            ? (int) $data['user_id']
            : $this->ownerId('video', (int) $data['video_id']);

        if ($blockedId === null) {
            return response()->json(['message' => 'User not found'], 404);
        }

        if ($blockedId === $blocker->id) {
            return response()->json(['message' => 'You cannot block yourself'], 422);
        }

        UserBlock::query()->firstOrCreate([
            'blocker_id' => $blocker->id,
            'blocked_id' => $blockedId,
        ]);

        ContentReport::query()->create([
            'reporter_id' => $blocker->id,
            'target_type' => 'user',
            'target_id' => $blockedId,
            'reason' => 'User blocked for abusive content',
            'status' => 'open',
        ]);

        $channelId = DB::table('channels')->where('user_id', $blockedId)->value('id');

        return response()->json([
            'message' => 'Blocked. Their content is removed from your feed.',
            'blocked_user_id' => $blockedId,
            'channel_id' => $channelId ? (int) $channelId : null,
        ]);
    }

    public function destroyAccount(Request $request)
    {
        SafetySchema::ensure();

        $user = $request->user();
        $channel = $user->channel;

        if ($channel) {
            foreach ($channel->videos()->get() as $video) {
                $video->deleteWithFiles();
            }
        }

        if (\Illuminate\Support\Facades\Schema::hasTable('payments')) {
            DB::table('payments')->where('user_id', $user->id)->delete();
        }
        if (\Illuminate\Support\Facades\Schema::hasTable('referrals')) {
            DB::table('referrals')
                ->where('referrer_id', $user->id)
                ->orWhere('referred_id', $user->id)
                ->delete();
        }
        $user->tokens()->delete();
        $user->delete();

        return response()->json([
            'message' => 'Your account has been permanently deleted.',
        ]);
    }

    private function ownerId(string $type, int $id): ?int
    {
        return match ($type) {
            'video' => Video::query()->find($id)?->channel?->user_id,
            'comment' => VideoComment::query()->find($id)?->user_id,
            'user' => DB::table('users')->where('id', $id)->exists() ? $id : null,
            default => null,
        };
    }
}
