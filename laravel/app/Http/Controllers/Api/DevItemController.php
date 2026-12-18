<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DevItem;
use App\Models\DevItemImage;
use App\Services\ImageSanitizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Admin-only (route middleware `admin`) development tracker. */
class DevItemController extends Controller
{
    private const MAX_IMAGES = 10;

    private function filtered(Request $request)
    {
        $q = DevItem::with(['creator:id,name', 'images']);

        if ($request->filled('type')) {
            $q->where('type', $request->type);
        }
        if ($request->filled('priority')) {
            $q->where('priority', $request->priority);
        }
        // status=active means anything not closed out
        if ($request->status === 'active') {
            $q->whereIn('status', ['open', 'in_progress']);
        } elseif ($request->filled('status')) {
            $q->where('status', $request->status);
        }
        if ($request->filled('search')) {
            $s = '%'.mb_strtolower($request->search).'%';
            $q->where(fn ($w) => $w->whereRaw('lower(title) like ?', [$s])->orWhereRaw('lower(description) like ?', [$s]));
        }

        return $q;
    }

    public function index(Request $request)
    {
        $items = $this->filtered($request)->latest('id')->limit(500)->get();

        return response()->json([
            'data' => $items,
            'counts' => [
                'open' => DevItem::where('status', 'open')->count(),
                'in_progress' => DevItem::where('status', 'in_progress')->count(),
                'resolved' => DevItem::where('status', 'resolved')->count(),
                'bugs_active' => DevItem::where('type', 'bug')->whereIn('status', ['open', 'in_progress'])->count(),
                'features_active' => DevItem::where('type', 'feature')->whereIn('status', ['open', 'in_progress'])->count(),
            ],
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(DevItem::TYPES)],
            'title' => 'required|string|max:255',
            'description' => 'nullable|string|max:20000',
            'console_output' => 'nullable|string|max:50000',
            'page_url' => 'nullable|string|max:500',
            'priority' => ['nullable', Rule::in(DevItem::PRIORITIES)],
        ]);

        $item = DevItem::create($data + [
            'priority' => $data['priority'] ?? 'normal',
            'user_agent' => substr((string) $request->userAgent(), 0, 500),
            'created_by' => $request->user()->id,
        ]);

        return response()->json($item->load(['creator:id,name', 'images']), 201);
    }

    public function show(DevItem $devItem)
    {
        return response()->json($devItem->load(['creator:id,name', 'images']));
    }

    public function update(Request $request, DevItem $devItem)
    {
        $data = $request->validate([
            'type' => ['sometimes', Rule::in(DevItem::TYPES)],
            'title' => 'sometimes|required|string|max:255',
            'description' => 'nullable|string|max:20000',
            'console_output' => 'nullable|string|max:50000',
            'priority' => ['sometimes', Rule::in(DevItem::PRIORITIES)],
            'status' => ['sometimes', Rule::in(DevItem::STATUSES)],
            'resolution_notes' => 'nullable|string|max:20000',
        ]);

        if (isset($data['status'])) {
            $closed = in_array($data['status'], ['resolved', 'wont_fix'], true);
            $data['resolved_at'] = $closed ? ($devItem->resolved_at ?? now()) : null;
        }

        $devItem->update($data);

        return response()->json($devItem->load(['creator:id,name', 'images']));
    }

    public function destroy(DevItem $devItem)
    {
        $devItem->delete();

        return response()->json(['message' => 'Deleted']);
    }

    /** Screenshots: several at once, up to MAX_IMAGES per item. Stored re-encoded, so only real images get in. */
    public function storeImages(Request $request, DevItem $devItem)
    {
        $request->validate([
            'images' => 'required|array|min:1|max:'.self::MAX_IMAGES,
            'images.*' => 'file|max:15360',
        ]);
        $files = $request->file('images');
        if ($devItem->images()->count() + count($files) > self::MAX_IMAGES) {
            throw ValidationException::withMessages(['images' => 'An item can have up to '.self::MAX_IMAGES.' images.']);
        }

        $prepared = [];   // all checked before any is stored
        foreach ($files as $f) {
            $bytes = (string) file_get_contents($f->getRealPath());
            if (! $mime = ImageSanitizer::sniff($bytes)) {
                throw ValidationException::withMessages(['images' => '"'.$f->getClientOriginalName().'" is not a JPEG, PNG or WebP image.']);
            }
            $prepared[] = [ImageSanitizer::reencode($bytes, $mime), $mime, Str::limit(basename($f->getClientOriginalName()), 120, '') ?: 'screenshot'];
        }
        foreach ($prepared as [$bytes, $mime, $name]) {
            $path = "dev_items/{$devItem->id}/".Str::uuid().'.'.ImageSanitizer::MIMES[$mime];
            Storage::disk(DevItemImage::DISK)->put($path, $bytes);
            $devItem->images()->create(['original_name' => $name, 'file_path' => $path, 'file_mime' => $mime, 'file_size' => strlen($bytes), 'uploaded_by' => $request->user()->id]);
        }

        return response()->json($devItem->load(['creator:id,name', 'images']), 201);
    }

    public function image(DevItem $devItem, int $imageId)
    {
        $image = $devItem->images()->findOrFail($imageId);
        abort_unless(Storage::disk(DevItemImage::DISK)->exists($image->file_path), 404);

        return Storage::disk(DevItemImage::DISK)->response($image->file_path, $image->original_name, [
            'Content-Type' => $image->file_mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    public function destroyImage(DevItem $devItem, int $imageId)
    {
        $devItem->images()->findOrFail($imageId)->delete();

        return response()->json($devItem->load(['creator:id,name', 'images']));
    }

    /** Markdown dump of the (filtered) list, ready to paste to Claude as the fix queue. */
    public function export(Request $request)
    {
        $request->mergeIfMissing(['status' => 'active']);
        $items = $this->filtered($request)->orderByRaw("case priority when 'critical' then 0 when 'high' then 1 when 'normal' then 2 when 'low' then 3 else 4 end")->orderBy('id')->get();

        $md = "# ForgeDesk development items ({$items->count()})\n\n".$items->map->toMarkdown()->implode("\n---\n\n");

        return response($md, 200, ['Content-Type' => 'text/markdown; charset=utf-8']);
    }
}
