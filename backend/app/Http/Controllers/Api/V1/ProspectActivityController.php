<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Prospect\StoreInteractionRequest;
use App\Http\Resources\ProspectInteractionResource;
use App\Http\Resources\ProspectNoteResource;
use App\Models\Prospect;
use App\Models\ProspectNote;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Historique des interactions et notes commerciales d'un prospect.
 */
class ProspectActivityController extends Controller
{
    public function interactions(Prospect $prospect): AnonymousResourceCollection
    {
        $this->authorize('view', $prospect);

        return ProspectInteractionResource::collection($prospect->interactions()->paginate(30));
    }

    public function storeInteraction(StoreInteractionRequest $request, Prospect $prospect): JsonResponse
    {
        $this->authorize('update', $prospect);

        $interaction = $prospect->interactions()->create([
            ...$request->validated(),
            'user_id' => $request->user()->id,
            'occurred_at' => $request->input('occurred_at', now()),
        ]);

        if ($interaction->occurred_at->greaterThan($prospect->last_contacted_at ?? now()->subCentury())) {
            $prospect->forceFill(['last_contacted_at' => $interaction->occurred_at])->save();
        }

        return (new ProspectInteractionResource($interaction))->response()->setStatusCode(201);
    }

    public function notes(Prospect $prospect): AnonymousResourceCollection
    {
        $this->authorize('view', $prospect);

        return ProspectNoteResource::collection($prospect->notes()->paginate(30));
    }

    public function storeNote(Request $request, Prospect $prospect): JsonResponse
    {
        $this->authorize('update', $prospect);
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);

        $note = $prospect->notes()->create([...$data, 'user_id' => $request->user()->id]);

        return (new ProspectNoteResource($note))->response()->setStatusCode(201);
    }

    public function destroyNote(Prospect $prospect, ProspectNote $note): JsonResponse
    {
        $this->authorize('update', $prospect);
        abort_unless($note->prospect_id === $prospect->id, 404);
        $note->delete();

        return response()->json(['message' => 'Note supprimée.']);
    }
}
