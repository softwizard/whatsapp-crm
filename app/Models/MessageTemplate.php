<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MessageTemplate extends Model
{
    use BelongsToWorkspace, HasFactory;

    protected $fillable = [
        'workspace_id', 'meta_template_id', 'name', 'language', 'category', 'status',
        'header_type', 'header_text', 'body', 'footer', 'components', 'rejection_reason',
    ];

    protected function casts(): array
    {
        return ['components' => 'array'];
    }

    public function isApproved(): bool
    {
        return $this->status === 'APPROVED';
    }

    /** Number of {{n}} placeholders in the body. */
    public function bodyParamCount(): int
    {
        preg_match_all('/\{\{(\d+)\}\}/', $this->body, $m);

        return $m[1] ? max(array_map('intval', $m[1])) : 0;
    }

    public function hasMediaHeader(): bool
    {
        return in_array($this->header_type, ['DOCUMENT', 'IMAGE', 'VIDEO'], true);
    }

    public function render(array $params): string
    {
        return preg_replace_callback('/\{\{(\d+)\}\}/', fn ($m) => $params[(int) $m[1] - 1] ?? $m[0], $this->body);
    }
}
