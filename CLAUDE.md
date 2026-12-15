# WhatsApp CRM – notes for AI agents

- Multi-tenant: every tenant table has `workspace_id` and uses `App\Models\Concerns\BelongsToWorkspace`, which scopes queries to the logged-in user's workspace. Webhooks and queued jobs have no user, so always set/filter `workspace_id` explicitly there.
- All sending goes through `App\Services\Messaging\Outbox` (which calls `SendGuard`). Never call `CloudApiClient` send methods directly from controllers.
- Meta Graph API version is `config('whatsapp.graph_version')`.
- Run `php artisan test` and `vendor/bin/pint` before committing.
