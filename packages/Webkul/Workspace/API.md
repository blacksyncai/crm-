# BlackSync CRM API

The CRM has two REST APIs, both served at `https://crm.blacksync.ai`. Each request carries a bearer token, and the token decides which workspace it reaches, so client workspaces use the same host.

## 1. BlackSync AI app connection: `/api/blacksync/v1`

This is what blacksync.si uses (its "BlackSync CRM" integration).

1. In the CRM, go to **Settings → BlackSync AI** and press **Create token**. It looks like `bsc_…` and is shown only once.
2. In blacksync.si, go to **Integrations → BlackSync CRM** and paste the token. Use `https://crm.blacksync.ai` as the CRM URL if it asks for one.

Header: `Authorization: Bearer bsc_…`

| Method | Path | What |
|---|---|---|
| GET | `/me` | Workspace and user the token belongs to |
| GET / POST | `/persons` | Search or create contacts (matched by email/phone, so no duplicates) |
| PATCH | `/persons/{id}` | Update a contact |
| GET | `/tags` | Tags |
| GET | `/pipelines` | Pipelines with stages |
| PUT | `/pipelines/by-name` | Create or update a pipeline and its stages by name (upsert) |
| GET / POST | `/leads` | Deals: list or create |
| GET / PATCH | `/leads/{id}` | Read or update a deal (stage, value…) |
| GET / POST | `/activities` | Calls and notes: list or log (recording, transcript, summary) |

## 2. General REST API: `/api/v1`

This one is for any other app or script.

1. In the CRM, go to **Settings → AI assistants (ChatGPT, Claude)** and create an API key.
2. The key's access setting decides whether it can only read or can also change records.

Header: `Authorization: Bearer <key>`

| Method | Path | What |
|---|---|---|
| GET | `/me` | Workspace, user, scopes |
| GET | `/pipelines`, `/schema`, `/team` | Pipelines and stages, fields and statuses, users |
| GET / POST | `/contacts`, `/companies`, `/opportunities` | Search (`?query=`) or create (duplicates are detected) |
| GET / PATCH | `/contacts/{id}`, `/companies/{id}`, `/opportunities/{id}` | Read or update |
| GET / POST | `/calls`, GET `/calls/{external_id}` | Calls: list, record (upsert by external id), read |
| POST | `/tasks`, `/notes` | Create a task or note |
| GET | `/radar` | Who to call next |

Every change is checked against the token owner's permissions and logged in the audit log. A missing or revoked token returns `401` JSON.

MCP is also available at `https://crm.blacksync.ai/mcp`, for ChatGPT and Claude.
