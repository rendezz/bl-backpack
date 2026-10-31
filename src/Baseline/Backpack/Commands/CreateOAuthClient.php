<?php

namespace Baseline\Backpack\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class CreateOAuthClient extends Command
{
    protected $signature = 'bl-backpack:oauth_client {name} {--redirect=* : Redirect URI (authorization code clients)} {--user= : User id the client acts as (enables client credentials)}';

    protected $description = 'Create an OAuth client. With --user a confidential client (client credentials) is created, otherwise a public PKCE client.';

    public function handle()
    {
        $userId = $this->option('user');
        $redirects = array_values(array_filter((array)$this->option('redirect')));
        if (!$userId && !$redirects) {
            $this->error('Provide at least one --redirect, or --user for a client credentials client.');
            return 1;
        }
        $secret = $userId ? Str::random(40) : null;
        $grants = $userId ? ['client_credentials'] : ['authorization_code', 'refresh_token'];
        if ($userId && $redirects) {
            $grants = ['authorization_code', 'refresh_token', 'client_credentials'];
        }
        $id = (string)Str::uuid();
        DB::table('bl_oauth_clients')->insert([
            'id' => $id,
            'name' => $this->argument('name'),
            'secret' => $secret ? Hash::make($secret) : null,
            'redirect_uris' => json_encode($redirects),
            'grant_types' => json_encode($grants),
            'user_id' => $userId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->info("client_id: $id");
        if ($secret) {
            $this->info("client_secret: $secret (shown once)");
        }

        return 0;
    }
}
