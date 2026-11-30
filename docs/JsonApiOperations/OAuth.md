# OAuth and MCP (claude.ai)

An opt-in OAuth 2.1 authorization server and a minimal MCP endpoint, so clients such as claude.ai custom
connectors can use the API. It is built on the [Sanctum setup](Authentication.md) (the `backpack` guard must use the
`bl-backpack` driver): access tokens are Sanctum personal access tokens whose abilities are the granted scopes, so
abilities, tenant scoping and enabled checks behave exactly as for normal bearer tokens. Passport is not required.

## Setup
1. Enable the API and OAuth: `BL_BACKPACK_API_ENABLED=true`, `BL_BACKPACK_OAUTH_ENABLED=true`.
2. `php artisan migrate` (the OAuth tables `bl_oauth_*` are loaded by the package when OAuth is enabled).
3. Serve the app over HTTPS and add the connector in claude.ai with the URL `https://your-app/mcp`.

## Endpoints
| Endpoint | Purpose |
|---|---|
| `GET /.well-known/oauth-protected-resource` | RFC 9728 metadata |
| `GET /.well-known/oauth-authorization-server` | RFC 8414 metadata |
| `POST /oauth/register` | RFC 7591 dynamic client registration (public PKCE clients, allow-listed redirect URIs) |
| `GET/POST /oauth/authorize` | login + consent page (authorization code, PKCE `S256` required) |
| `POST /oauth/token` | `authorization_code`, `refresh_token` (rotated on use), `client_credentials` |
| `GET /oauth/userinfo` | identifies the user behind a bearer access token: `sub` (user id) plus any `registerAuthAttributes()` values; 401 if the token is invalid or expired |
| `POST /mcp` | MCP (`initialize`, `tools/list`, `tools/call`); 401 with `WWW-Authenticate` carries the metadata URL |

The paths are set in `bl-backpack.api.oauth` together with scopes (`jsonapi` by default, or `crud:<basename>:<operation>`,
`global`), token lifetimes and `allowed_redirect_uris` (claude.ai's callback is allowed by default; set
`registration_enabled` to `false` to disable dynamic registration).

## Clients without dynamic registration
`php artisan bl-backpack:oauth_client "Name" --redirect=https://example.com/callback` creates a public PKCE client.
`--user=<id>` creates a confidential client acting as that user for `client_credentials` (the secret is shown once).

## Adding the connector to claude.ai
Requirements: the app must be reachable from the internet over HTTPS (claude.ai connects from Anthropic's servers, so `localhost` does not work; use a tunnel such as ngrok or Cloudflare Tunnel for local development). The URLs in the discovery metadata come from the request URL, so make sure Laravel sees `https` and the public host (set `APP_URL`, `URL::forceScheme('https')` or trusted proxies when behind a proxy or tunnel). The `links` of MCP tool results use the scheme and host of `APP_URL` too, so set it to the public URL.

1. Complete the [Setup](#setup) above and check `https://your-app/.well-known/oauth-authorization-server` and `https://your-app/.well-known/oauth-protected-resource` return JSON with `https` URLs.
2. Leave `registration_enabled` on (claude.ai registers itself) and keep `https://claude.ai/api/mcp/auth_callback` in `allowed_redirect_uris` (the default). Add `https://claude.com/api/mcp/auth_callback` too if your claude.ai account uses that domain (also in the default).
3. In claude.ai open **Settings > Connectors > Add custom connector** (Team and Enterprise: an owner adds it under **Organization settings > Connectors**, then members connect it from their own Settings > Connectors). Custom connectors need a plan that supports them.
4. Enter a name and the MCP URL `https://your-app/mcp` (the `bl-backpack.api.oauth.mcp_path`), then **Add**. Leave any advanced OAuth client id/secret fields empty, dynamic client registration provides them.
5. Click **Connect**. claude.ai opens the login and consent page of your app: log in with a Backpack user and click **Authorize**. The connector then shows as connected.
6. In a chat enable the connector from the tools menu. Claude can now call the tools, one per JSON:API route (e.g. `invoice_index`), as the user who authorized, with that user's tenant and permissions.

Troubleshooting:
- *Cannot connect / "couldn't reach server"*: the URL is not public or not HTTPS, or `/mcp` returns a non-JSON error. Check `POST https://your-app/mcp` without a token returns 401 with a `WWW-Authenticate: Bearer resource_metadata=...` header.
- *Invalid client or redirect URI on the consent page*: the callback is missing from `allowed_redirect_uris`.
- *Authorization works but tools fail with 403*: the user is disabled or the token scope lacks the needed ability (see `bl-backpack.api.oauth.scopes`), or the controller has no `'json_api_routes' => true`.
- *Tools list is empty or missing a controller*: the controller has no `'mcp_tools' => true` (or `'readonly'`) in its `$crud_config`.
- *Tool list is empty*: no controller opted in to the API (`docs/JsonApiOperations/Enabling.md`), or `BL_BACKPACK_API_ENABLED` is off.
- To disconnect, remove the connector in claude.ai and delete the user's `oauth:` tokens (the Sanctum `personal_access_tokens` rows named `oauth:<client name>`).

## Testing with Postman
1. Enable OAuth, run `php artisan migrate`, add `https://oauth.pstmn.io/v1/callback` to `bl-backpack.api.oauth.allowed_redirect_uris`, then
   `php artisan bl-backpack:api_spec` and import the generated collection and environment from `public/bl-backpack/api/`.
   Select the environment and check `bl_backpack_base_url`.
2. **Register client** (OAuth folder): stores `bl_backpack_oauth_client_id`. Skip this if you created a client with `bl-backpack:oauth_client`
   (then put its id in the environment).
3. **Authorize (open in a browser)**: send it once (it generates the PKCE verifier and challenge), then copy the request URL
   (Postman console or the request's URL bar) into a browser. Log in and click Authorize. The browser redirects to
   `https://oauth.pstmn.io/v1/callback?code=...`: copy the `code` value into the `bl_backpack_oauth_code` environment variable.
   Do not send Authorize again before the next step, it replaces the verifier.
4. **Token: authorization code**: exchanges the code (single use, valid for `auth_code_minutes`) and stores the access token in
   `bl_backpack_token` and the refresh token in `bl_backpack_oauth_refresh_token`.
5. Send any CRUD request, or **MCP: list tools**. They use `bl_backpack_token` as the bearer token.
6. **Token: refresh** rotates the tokens (the old refresh token stops working). **Token: client credentials** needs a client created
   with `--user=<id>`; put its id and secret in `bl_backpack_oauth_client_id` and `bl_backpack_oauth_client_secret`.

Alternatively, use Postman's own helper on a request: Authorization tab, type OAuth 2.0, grant type *Authorization Code (With PKCE)*,
callback URL `https://oauth.pstmn.io/v1/callback` (tick *Authorize using browser*), auth URL `{{base}}/oauth/authorize`,
access token URL `{{base}}/oauth/token`, your client id, empty secret, code challenge method SHA-256, scope `jsonapi`.

Checks worth running: `POST /mcp` without a token returns 401 with a `WWW-Authenticate` header; re-using a code or refresh token
returns `invalid_grant`; an authorize request without `code_challenge` redirects with `error=invalid_request`.

## MCP tools
Every JSON:API route of a controller that sets `'mcp_tools' => true` becomes a tool named after its route (e.g. `invoice.index` becomes `invoice_index`) with
`params` (path parameters), `query` (JSON:API query parameters) and `body` (JSON:API document) arguments. Calls are
dispatched as internal JSON:API requests with the caller's token, so errors and permissions match the HTTP API.

`'mcp_tools' => 'readonly'` publishes only the read tools (no `create`, `update` or `destroy`). MCP tools are a subset of the published API routes: a controller with `'json_api_routes' => 'readonly'` gets read-only tools whatever `mcp_tools` is set to, and a controller without `'json_api_routes'` gets no tools.
`php artisan bl-backpack:api_spec` documents the OAuth endpoints in the OpenAPI spec (`OAuth` tag, `oauth2` scheme) and the Postman collection (`OAuth` folder). The MCP endpoint is listed separately under the `AI Integration` tag in OpenAPI and the `AI Integration` folder in Postman. See [API spec](ApiSpec.md#postman). To use the Postman requests, add `https://oauth.pstmn.io/v1/callback` to `allowed_redirect_uris`.

[Back to the table of contents](../JsonApiOperations.md)
