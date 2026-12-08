<?php

declare(strict_types=1);

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;

class OAuthAgentClient extends Model
{
    protected $table = 'oauth_agent_clients';

    protected $fillable = [
        'client_id',
        'client_name',
        'redirect_uris',
    ];

    protected $casts = [
        'redirect_uris' => 'array',
    ];

    public function allowsRedirectUri(string $uri): bool
    {
        return in_array($uri, $this->redirect_uris, true);
    }
}
