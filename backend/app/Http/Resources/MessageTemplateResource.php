<?php

namespace App\Http\Resources;

use App\Models\MessageTemplate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin MessageTemplate */
class MessageTemplateResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'is_global' => $this->user_id === null,
            'name' => $this->name,
            'type' => EnumValue::of($this->type),
            'tone' => EnumValue::of($this->tone),
            'channel' => EnumValue::of($this->channel),
            'body' => $this->body,
        ];
    }
}
