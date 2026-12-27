<?php

namespace App\Http\Middleware;

use App\Models\GraphicItem;
use App\Models\TickerGroup;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class StudioSaveReceipt
{
    public function handle(Request $request, Closure $next): Response
    {
        $id = $request->header('X-Studio-Save');
        if ($id === null) {
            return $next($request);
        }
        abort_unless(Str::isUuid($id), 422);
        $user = $request->user();
        $key = ['user_id' => $user->id, 'workspace_id' => $user->workspaceId(), 'request_id' => $id];
        $digest = hash('sha256', $request->method().' '.$request->path().' '.$request->getContent());

        return DB::transaction(function () use ($user, $key, $digest, $request, $next) {
            $user->newQuery()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $receipt = DB::table('studio_save_receipts')->where($key)->first();
            if ($receipt) {
                abort_unless($receipt->digest === $digest, 409, 'Your earlier save succeeded. Reopen the saved item in the library to apply your latest edits.');
                $model = $request->is('studio/ticker/*') ? TickerGroup::query() : GraphicItem::query();

                return response()->json($model->where('user_id', $key['workspace_id'])->findOrFail($receipt->item_id));
            }
            $response = $next($request);
            if ($response->isSuccessful()) {
                DB::table('studio_save_receipts')->insert([...$key, 'digest' => $digest, 'item_id' => $response->getData()->id]);
            }

            return $response;
        });
    }
}
