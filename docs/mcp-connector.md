# Claude connector (read-only MCP server)

Lets Claude look things up in ForgeDesk, from computers on the shop network. It can't change anything. Claude Code calls
`POST /mcp` with a personal token, and each person sees only what their ForgeDesk role allows.

Whatever a tool returns is sent to Anthropic. Prices and customer details are currently included.

## Set it up

1. Install: `composer install`, then `php artisan migrate`. The container rebuilds its route and config caches on start.
2. Issue a token on the server. It is shown once:

   ```bash
   docker compose exec app php artisan mcp:tokens someone@example.com --name="Office PC"
   ```

3. On that person's computer, with ForgeDesk's own address (use HTTPS where available, since the token travels with every call):

   ```bash
   claude mcp add --transport http --scope user forgedesk https://FORGEDESK-ADDRESS/mcp --header "Authorization: Bearer fdmcp_..."
   ```

`php artisan mcp:tokens` lists tokens and `--revoke=ID` ends one. Tokens last a year (`--days` changes that). They stop
working at once when the account is deactivated or its password changes.

## Tools

| Tool | Returns | Permission |
|---|---|---|
| `search_products` | Products with on hand, committed, available, on order | `inventory.view` |
| `get_product` | One product: bins, reorder settings, supplier, open reservations (needs `jobs.view`) | `inventory.view` |
| `get_job` | A job with reservations and short items; work orders and shipments with their own permissions | `jobs.view` |

Prices need `pricing.view`. To leave something out for everyone, remove its field from the tool.

## How it stays safe

- **Read-only in the database.** Each tool runs in a Postgres `READ ONLY` transaction, so a write fails even if someone codes one.
- **The token opens nothing else.** It lives in `mcp_tokens`, not with Sanctum's tokens, which work on every `/api` route
  and expire after 8 hours in production.
- **New tools** must extend `ReadOnlyTool` (a test checks), which applies the permission, price hiding and logging. List fields
  by name, and cap rows at 50.
- **Log:** `storage/logs/mcp-*.log` has the user, tool and arguments of each call for 90 days. Production doesn't keep
  `storage/logs` when the container is replaced.
- Staff-typed notes could contain instructions aimed at Claude. This connector can't act on them, but another connector in
  the same chat might.

## Later: claude.ai and the Enterprise plan

claude.ai on the web and phones calls connectors from Anthropic's cloud, which can't reach ForgeDesk on the LAN. The Enterprise
plan includes [MCP tunnels](https://platform.claude.com/docs/en/agents-and-tools/mcp-tunnels/claude-enterprise/overview),
which connect outward from our network, so ForgeDesk would stay off the internet.

A company-wide connector with a fixed token gives everybody that token's access. For each person to keep their own
permissions, add OAuth sign-in first. In a 2026-12-23 dry run, `laravel/passport` with unrestricted updates changed about 60
packages. `/login` also has no "return to where you were" step, which OAuth needs. See
[Claude's sign-in requirements](https://claude.com/docs/connectors/building/authentication) and
[Laravel MCP](https://laravel.com/docs/12.x/mcp).

Next tools to consider: low stock list, open work orders, open purchase orders, this week's shipments.
