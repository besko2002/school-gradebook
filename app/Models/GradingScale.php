<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GradingScale extends Model
{
    public const DEFAULT_BANDS = [
        ['letter' => 'A', 'min_percentage' => '90.00', 'max_percentage' => '100.00', 'gpa_points' => '4.00', 'sort_order' => 1],
        ['letter' => 'B', 'min_percentage' => '80.00', 'max_percentage' => '89.99', 'gpa_points' => '3.00', 'sort_order' => 2],
        ['letter' => 'C', 'min_percentage' => '70.00', 'max_percentage' => '79.99', 'gpa_points' => '2.00', 'sort_order' => 3],
        ['letter' => 'D', 'min_percentage' => '60.00', 'max_percentage' => '69.99', 'gpa_points' => '1.00', 'sort_order' => 4],
        ['letter' => 'F', 'min_percentage' => '0.00', 'max_percentage' => '59.99', 'gpa_points' => '0.00', 'sort_order' => 5],
    ];

    protected $fillable = [
        'name',
        'letter',
        'min_percentage',
        'max_percentage',
        'gpa_points',
        'is_default',
        'sort_order',
    ];

    protected $casts = [
        'min_percentage' => 'decimal:2',
        'max_percentage' => 'decimal:2',
        'gpa_points' => 'decimal:2',
        'is_default' => 'boolean',
        'sort_order' => 'integer',
    ];
}
