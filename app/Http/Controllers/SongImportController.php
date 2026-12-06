<?php

namespace App\Http\Controllers;

use App\Models\GraphicItem;
use App\Models\StudioState;
use App\Models\User;
use App\SongImport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class SongImportController extends Controller
{
    public function show(Request $request): Response
    {
        $script = Str::before(file_get_contents(public_path('song-library-trial.js')), "\nconst bookmark =");
        $destination = route('songs.import');
        $bookmark = 'javascript:'.rawurlencode('void ('.$script.')('.json_encode(['destination' => $destination]).')');

        return Inertia::render('SongImport', ['bookmarkUrl' => $bookmark, 'workspaceName' => StudioState::forUser(User::findOrFail($request->user()->workspaceId()))->branding['name'] ?? 'your shared workspace']);
    }

    public function preview(Request $request, SongImport $importer): JsonResponse
    {
        $data = $this->payload($request);

        return response()->json(['rows' => $importer->rows($data['songs'], $request->user()->workspaceId())])->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request, SongImport $importer): JsonResponse
    {
        $data = $this->payload($request);
        $selection = $request->validate(['selected' => ['required', 'array', 'min:1', 'max:100'], 'selected.*' => ['required', 'integer', 'min:0', 'distinct'], 'allow_copies' => ['required', 'boolean'], 'confirmed' => ['required', 'accepted'], 'batch_id' => ['required', 'uuid']]);
        foreach ($selection['selected'] as $index) {
            abort_unless(array_key_exists($index, $data['songs']), 422, 'Choose an available song.');
        }
        $workspaceId = $request->user()->workspaceId();
        $hash = hash('sha256', json_encode([$data['songs'], $selection['selected'], $selection['allow_copies']]));
        $result = DB::transaction(function () use ($workspaceId, $data, $selection, $hash, $importer, $request): array {
            User::lockForUpdate()->findOrFail($workspaceId);
            $receipt = DB::table('song_import_receipts')->where('user_id', $workspaceId)->where('batch_id', $selection['batch_id'])->first();
            if ($receipt) {
                abort_unless(hash_equals($receipt->payload_hash, $hash), 409, 'This batch identifier was already used for a different selection.');

                return json_decode($receipt->result, true);
            }
            $rows = $importer->rows($data['songs'], $workspaceId);
            $branding = StudioState::forUser(User::findOrFail($workspaceId))->branding;
            $result = ['imported' => 0, 'skipped' => 0, 'items' => [], 'skipped_rows' => []];
            foreach ($selection['selected'] as $index) {
                $row = $rows[$index];
                if ($row['status'] === 'invalid' || ($row['status'] !== 'new' && ! $selection['allow_copies'])) {
                    $result['skipped']++;
                    $result['skipped_rows'][] = ['index' => $index, 'reason' => $row['status']];

                    continue;
                }
                $sections = array_map(fn (array $section) => [...$section, 'id' => (string) Str::uuid()], $row['sections']);
                $item = GraphicItem::create(['user_id' => $workspaceId, 'kind' => 'song', 'title' => $row['title'], 'artist' => $row['artist'], 'lyrics' => $row['lyrics'], 'sections' => $sections, 'config' => ['name' => '', 'subtitle' => '', 'body' => '', 'reference' => '', 'template' => 'plain', 'layout' => 'full', 'background' => $branding['background'] ?? '#172239', 'foreground' => $branding['foreground'] ?? '#FFFFFF', 'accent' => $branding['accent'] ?? '#B89A5A', 'logo_id' => $branding['logo_id'] ?? null, 'font_size' => 86, 'bold' => true, 'italic' => false, 'text_align' => 'center', 'transparent' => false], 'import_source' => ['provider' => 'cloudofworship', 'id' => $row['id'], 'churchId' => $row['churchId'], 'imported_by' => $request->user()->id, 'imported_at' => now()->toISOString(), 'scope' => 'browser-cache']]);
                $result['imported']++;
                $result['items'][] = $item->only('id', 'title');
            }
            DB::table('song_import_receipts')->insert(['user_id' => $workspaceId, 'batch_id' => $selection['batch_id'], 'payload_hash' => $hash, 'result' => json_encode($result), 'created_at' => now(), 'updated_at' => now()]);

            return $result;
        });

        return response()->json($result);
    }

    private function payload(Request $request): array
    {
        abort_if(strlen($request->getContent()) > 8 * 1024 * 1024, 413, 'This transfer is larger than 8 MB. Use a smaller song selection.');

        return $request->validate(['source' => ['required', 'in:cloudofworship'], 'version' => ['required', 'integer', 'in:1'], 'songs' => ['required', 'array', 'list', 'min:1', 'max:5000'], 'songs.*' => ['required', 'array']]);
    }
}
