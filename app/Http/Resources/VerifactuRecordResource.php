<?php

namespace Crater\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class VerifactuRecordResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array
     */
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'invoice_id' => $this->invoice_id,
            'invoice_number' => $this->invoice->invoice_number,
            'hash' => $this->hash,
            'previous_hash' => $this->previous_hash,
            'payload' => $this->payload,
            'generated_at' => $this->generated_at,
        ];
    }
}
