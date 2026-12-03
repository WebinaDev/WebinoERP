<?php

namespace Modules\Platform\Entities;

use Illuminate\Database\Eloquent\Model;

class StudioLicense extends Model
{
    protected $table = 'studio_licenses';

    protected $fillable = ['tenant_id', 'revision', 'operation', 'status', 'key_id', 'envelope', 'payload_sha256', 'issued_at', 'expires_at', 'webhook_status', 'requested_ip'];

    protected function casts(): array
    {
        return [
            'tenant_id' => 'integer',
            'revision' => 'integer',
            'issued_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function envelopeArray(): array
    {
        return json_decode($this->envelope, true);
    }
}
