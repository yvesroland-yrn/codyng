<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Channel;
use App\Enums\MessageTone;
use App\Enums\MessageType;
use App\Http\Controllers\Controller;
use App\Http\Resources\MessageTemplateResource;
use App\Models\MessageTemplate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * Modèles de messages : globaux (créés par un administrateur) ou personnels.
 */
class MessageTemplateController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $f = $request->validate([
            'type' => ['nullable', Rule::enum(MessageType::class)],
            'tone' => ['nullable', Rule::enum(MessageTone::class)],
        ]);

        return MessageTemplateResource::collection(
            MessageTemplate::where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', $request->user()->id))
                ->when($f['type'] ?? null, fn ($q, $v) => $q->where('type', $v))
                ->when($f['tone'] ?? null, fn ($q, $v) => $q->where('tone', $v))
                ->orderBy('name')->get()
        );
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, true);
        $global = (bool) ($data['global'] ?? false);
        abort_if($global && ! $request->user()->can('settings.manage'), 403);

        $template = MessageTemplate::create([
            ...collect($data)->except('global')->all(),
            'user_id' => $global ? null : $request->user()->id,
        ]);

        return (new MessageTemplateResource($template))->response()->setStatusCode(201);
    }

    public function update(Request $request, MessageTemplate $template): MessageTemplateResource
    {
        $this->authorizeTemplate($request, $template);
        $template->update(collect($this->validated($request, false))->except('global')->all());

        return new MessageTemplateResource($template);
    }

    public function destroy(Request $request, MessageTemplate $template): JsonResponse
    {
        $this->authorizeTemplate($request, $template);
        $template->delete();

        return response()->json(['message' => 'Modèle supprimé.']);
    }

    private function validated(Request $request, bool $creating): array
    {
        $req = $creating ? 'required' : 'sometimes';

        return $request->validate([
            'name' => [$req, 'string', 'max:160'],
            'type' => [$req, Rule::enum(MessageType::class)],
            'tone' => [$req, Rule::enum(MessageTone::class)],
            'channel' => ['sometimes', Rule::enum(Channel::class)],
            'body' => [$req, 'string', 'max:4000'],
            'global' => ['sometimes', 'boolean'],
        ]);
    }

    private function authorizeTemplate(Request $request, MessageTemplate $template): void
    {
        $user = $request->user();
        abort_unless(
            $template->user_id === $user->id || ($template->user_id === null && $user->can('settings.manage')),
            403
        );
    }
}
