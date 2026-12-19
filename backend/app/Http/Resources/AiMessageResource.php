<?php

namespace App\Http\Resources;

use App\Models\AiMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AiMessage */
class AiMessageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $action = $this->pending_action;

        return [
            'id' => $this->id,
            'role' => $this->role,
            'content' => $this->content,
            'tools_used' => collect($this->tool_calls ?? [])->pluck('name')->unique()->values(),
            'action' => $action ? [
                'tool' => $action['tool'],
                'summary' => $action['summary'] ?? null,
                'input' => $action['input'] ?? [],
                'status' => $this->action_status,
                'result' => $action['result'] ?? null,
            ] : null,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
