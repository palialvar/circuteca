<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['user_id', 'endpoint_hash', 'subscription'])]
class PushSubscription extends Model
{
    protected $hidden = ['subscription', 'endpoint_hash'];

    protected function casts(): array
    {
        return ['subscription' => 'encrypted:array'];
    }

    public static function endpointAllowed(string $endpoint): bool
    {
        $url = parse_url($endpoint);
        if (! $url || ($url['scheme'] ?? '') !== 'https' || isset($url['user']) || isset($url['pass'])
            || isset($url['fragment']) || (isset($url['port']) && $url['port'] !== 443)) return false;

        $host = strtolower($url['host'] ?? '');
        foreach (config('webpush.endpoint_hosts') as $allowed) {
            if ($host === $allowed || str_ends_with($host, '.'.$allowed)) return true;
        }
        return false;
    }
}
