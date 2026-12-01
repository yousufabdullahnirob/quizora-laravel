<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['user_id', 'type', 'title', 'body', 'link', 'is_read'])]
class AppNotification extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'notifications';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_read' => 'boolean'];
    }
}
