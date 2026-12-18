<?php

namespace App\Http\Controllers;

use App\Models\BoxLabel;
use App\Models\FieldSyncLog;
use App\Models\User;
use App\Services\Fleet\FieldSync;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Direct box labels from a phone of a box-label role (User::BOX_LABEL_ROLES) (sync contract v11). When the phone can reach ForgeDesk (usually on the
 * shop wifi) it sends a box-label submission here and the label prints at once, instead of waiting for the 2-minute sync.
 * The same submission also travels through the field app as usual; both paths share field_sync_log by submission_uuid,
 * so whichever arrives second is skipped.
 *
 * No session or cookie: the phone's page is on the field app's domain. It sends its ForgeDesk user id and the per-user
 * token that sync-out published (FieldSync::directToken). Only box-label kinds are accepted, and only from the box-label roles.
 */
class FieldDirectController extends Controller
{
    private const KINDS = ['box_label_save', 'box_label_print'];

    public function ping()
    {
        abort_unless(config('fleet.direct.enabled'), 404);

        return $this->cors(response()->json(['ok' => true]));
    }

    public function preflight()
    {
        return $this->cors(response()->noContent());
    }

    public function submit(Request $request, FieldSync $sync)
    {
        abort_unless(config('fleet.direct.enabled'), 404);

        $id = (int) $request->header('X-Field-User');
        $user = $id ? User::find($id) : null;
        $token = (string) $request->header('X-Field-Token');
        if (! $user || $token === '' || ! hash_equals(FieldSync::directToken($user), $token)
            || ! $user->is_active || $user->is_disabled || ! $user->mobile_app_access || ! $user->canMakeBoxLabels()) {
            return $this->cors(response()->json(['error' => 'Not allowed.'], 403));
        }

        $data = $request->validate([
            'submission_uuid' => 'required|uuid',
            'kind' => 'required|in:'.implode(',', self::KINDS),
            'asset_number' => 'required|string|max:30',
            'submitted_at' => 'nullable|string|max:40',
            'payload' => 'required|array',
        ]);
        $uuid = strtolower($data['submission_uuid']);

        $seen = FieldSyncLog::where('submission_uuid', $uuid)->first();
        if ($seen) {
            [$status, $error, $targetId] = [$seen->status, $seen->error, $seen->target_type === 'box_label' ? $seen->target_id : null];
            $duplicate = true;
        } else {
            [$status, $error, $target] = $sync->handle((object) [
                'submission_uuid' => $uuid,
                'kind' => $data['kind'],
                'asset_number' => $data['asset_number'],
                'submitted_by' => Str::limit($user->full_name ?: $user->name, 100, ''),
                'submitted_by_user_id' => $user->id,
                'submitted_at' => $data['submitted_at'] ?? null,
                'payload' => json_encode($data['payload']),
            ], null);
            $targetId = ($target[0] ?? null) === 'box_label' ? $target[1] : null;
            $duplicate = false;
        }

        $box = $targetId ? BoxLabel::find($targetId) : null;

        return $this->cors(response()->json([
            'status' => $status,
            'duplicate' => $duplicate,
            'error' => $error,
            'box' => $box ? $sync->boxRow($box) : null,
        ]));
    }

    /**
     * Any origin may call (the token is the credential, no cookies are involved). Private Network Access: Chrome asks
     * before a public page (the field app) reaches a LAN address, and needs the allow header on the preflight.
     */
    private function cors($response)
    {
        return $response->withHeaders([
            'Access-Control-Allow-Origin' => '*',
            'Access-Control-Allow-Methods' => 'GET, POST, OPTIONS',
            'Access-Control-Allow-Headers' => 'Content-Type, X-Field-User, X-Field-Token',
            'Access-Control-Allow-Private-Network' => 'true',
            'Access-Control-Max-Age' => '600',
            'Cache-Control' => 'no-store',
        ]);
    }
}
