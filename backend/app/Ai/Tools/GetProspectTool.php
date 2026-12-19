<?php

namespace App\Ai\Tools;

use App\Models\Prospect;
use App\Models\User;

class GetProspectTool extends AgentTool
{
    public function name(): string
    {
        return 'get_prospect';
    }

    public function description(): string
    {
        return "Fiche complète d'un prospect : informations, 20 dernières interactions, notes, relances en attente, ventes.";
    }

    public function parameters(): array
    {
        return ['properties' => ['prospect_id' => ['type' => 'integer']], 'required' => ['prospect_id']];
    }

    public function rules(): array
    {
        return ['prospect_id' => ['required', 'integer']];
    }

    public function execute(User $user, array $input): array
    {
        $p = Prospect::visibleTo($user)->with([
            'interactions' => fn ($q) => $q->limit(20),
            'notes' => fn ($q) => $q->limit(20),
            'reminders' => fn ($q) => $q->where('status', 'pending'),
            'sales.items.product',
        ])->find($input['prospect_id']);

        if (! $p) {
            return ['error' => 'Prospect introuvable dans les données accessibles.'];
        }

        return Presenters::prospect($p) + [
            'consentement' => $p->consent_status?->label(),
            'interactions' => $p->interactions->map(fn ($i) => [
                'date' => $i->occurred_at->toDateTimeString(), 'type' => $i->type->label(), 'resume' => $i->summary, 'resultat' => $i->outcome,
            ])->all(),
            'notes' => $p->notes->map(fn ($n) => ['date' => $n->created_at->toDateString(), 'texte' => $n->body])->all(),
            'relances_en_attente' => $p->reminders->map(fn ($r) => ['date' => $r->due_at->toDateTimeString(), 'type' => $r->type->label(), 'note' => $r->note])->all(),
            'achats' => $p->sales->where('status', 'confirmed')->map(fn ($s) => [
                'date' => $s->sold_at->toDateString(), 'montant' => (float) $s->total_amount,
                'produits' => $s->items->map(fn ($i) => $i->product?->name.' x'.$i->quantity)->all(),
            ])->values()->all(),
        ];
    }
}
