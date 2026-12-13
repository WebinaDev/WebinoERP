<?php

namespace Modules\Hrm\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HrmOrgPosition extends Model
{
    protected $table = 'hrm_org_positions';

    /**
     * Real columns of hrm_org_positions (parity schema: title/department/
     * parent_id/sort_order/is_active + later incumbent_employee_id ALTER).
     * The phase-B column names (code/department_id/parent_position_id/…)
     * never exist because the parity migration creates the table first.
     */
    protected $fillable = [
        'title',
        'department',
        'parent_id',
        'sort_order',
        'is_active',
        'incumbent_employee_id',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function department(): BelongsTo
    {
        return $this->belongsTo(HrmDepartment::class, 'department_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(HrmOrgStructureHistory::class, 'position_id');
    }

    /** Employee currently occupying this position (hrm_org_positions.incumbent_employee_id). */
    public function incumbent(): BelongsTo
    {
        return $this->belongsTo(HrmEmployee::class, 'incumbent_employee_id');
    }

    /** Succession plans registered against this position. */
    public function successors(): HasMany
    {
        return $this->hasMany(HrmSuccessionPlan::class, 'position_id');
    }
}
