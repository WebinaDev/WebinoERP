<?php

namespace Modules\Platform\Entities;

use Illuminate\Database\Eloquent\Model;

class StudioLicenseTenant extends Model
{
    protected $table = 'studio_license_tenants';

    protected $primaryKey = 'tenant_id';

    public $incrementing = false;

    protected $fillable = ['tenant_id', 'name', 'domains', 'modules', 'limits', 'term_days', 'webhook_url', 'last_revision', 'is_test'];

    protected function casts(): array
    {
        return [
            'tenant_id' => 'integer',
            'domains' => 'array',
            'modules' => 'array',
            'limits' => 'array',
            'term_days' => 'integer',
            'last_revision' => 'integer',
            'is_test' => 'boolean',
        ];
    }
}
