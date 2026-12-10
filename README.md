# TeamsBundle

Bundle for the [PuMuKIT Video Platform 5.1](https://github.com/pumukit/PuMuKIT/tree/5.1.x). It creates the endpoints
that receive the Microsoft Teams recordings that the users import from the PuMuKIT Teams app, and adds them to their
personal series.

## Installation

```bash
composer require teltek/pumukit-teams-bundle
```

If Symfony Flex does not do it, add the bundle to `config/bundles.php`:

```php
Pumukit\TeamsBundle\PumukitTeamsBundle::class => ['all' => true],
```

Import its routes, for example in `config/routes/pumukit_teams.yaml`:

```yaml
pumukit_teams:
    resource: "@PumukitTeamsBundle/Resources/config/routing.yml"
    prefix:   /
```

Configure the app registration of the Teams app and the tenant of the institution in
`config/packages/pumukit_teams.yaml`. PuMuKIT does not start without it:

```yaml
pumukit_teams:
    client_id: 'dbc1439d-d67a-4025-b038-13e0deceab7c'
    tenants: ['<tenant ID of the institution>']
```

The tenant ID of an institution is in **Azure Portal → Microsoft Entra ID → Overview**.

Give the **Access the Teams API** permission (`ROLE_ACCESS_TEAMS_API`) to the permission profiles of the users that
import recordings, in **PuMuKIT admin → Permission profiles**.

No change in `security.yaml` is needed: the bundle validates the token itself.

## Configuration

| Option | Default | Description |
|--------|---------|-------------|
| `client_id` | required | Application (client) ID of the Azure AD app registration of the Teams app |
| `tenants` | required, at least one | Azure AD tenant IDs (GUIDs) whose users can import recordings |
| `jwks_uri` | `https://login.microsoftonline.com/common/discovery/v2.0/keys` | URL of the public keys that sign the Teams tokens |

The keys are cached in the `cache.app` pool of PuMuKIT.

## API

| Route | Parameters | Response |
|-------|------------|----------|
| `POST /teams/check` | `teamsId`, `contentHash` (optional) | `{"imported": true}` or `{"imported": false}` |
| `POST /teams/import` | `teamsId`, `file`, optional: `contentHash`, `origin`, `teamId`, `channelId`, `title` | `"Imported!"`, or `409` `{"imported": true}` if the user already imported it |

Optional parameters:

| Parameter | Description |
|-----------|-------------|
| `contentHash` | OneDrive `quickXorHash` of the file: Base64 of 28 characters (`^[A-Za-z0-9+/]{27}=$`) |
| `origin` | `meeting`, `onedrive` or `channel` |
| `teamId`, `channelId` | Teams team and channel of the recording, up to 256 characters |
| `title` | Title of the new multimedia object, in all the languages of `pumukit.locales` |

A recording counts as already imported **per PuMuKIT user**: the user of the token has an object with the same
`teamsId` or, if `contentHash` is sent, the same `contentHash`. Another user can import the same recording. The
values are saved in the properties `teamsId`, `teamsImportedBy` (id of the user), `teamsContentHash`, `teamsOrigin`,
`teamsTeamId` and `teamsChannelId` of the multimedia object.

Both routes need the Teams SSO token of the user in `Authorization: Bearer`, the one that
`microsoftTeams.authentication.getAuthToken()` returns in the Teams app. The recording is imported for the user of
the token; the `email` field of the request is ignored. PuMuKIT accepts the token if:

- it is signed with one of the Microsoft keys of `jwks_uri`, which are cached for a day and fetched again, at most
  every 5 minutes, when a token has an unknown key;
- it has not expired, with 2 minutes of margin;
- its tenant (`tid`) is one of `tenants`, and its issuer is the one of that tenant, version 1 or 2;
- its audience is `client_id` or the Application ID URI `api://{domain}/{client_id}`, and it has the `access_as_user`
  scope;
- its `email`, `preferred_username` or `upn` claim is the email of an enabled PuMuKIT user, without case distinction,
  with the `ROLE_ACCESS_TEAMS_API` permission.

The user is matched by the `email` claim of the token, then by `preferred_username` and `upn`, against the email of
the PuMuKIT user, so the PuMuKIT users must have the same email as the account they use in Teams; otherwise they get
`403`.

If the request is not accepted, the routes answer:

| Status | When |
|--------|------|
| `401` | The token is missing or not valid. With `WWW-Authenticate: Bearer` |
| `403` | There is no enabled PuMuKIT user with the email of the token and the `ROLE_ACCESS_TEAMS_API` permission |
| `400` | `teamsId` is missing, `contentHash`, `origin`, `teamId` or `channelId` are not valid, or the file is missing or was not uploaded correctly |
| `409` | `/teams/import` only: the user already imported the recording |
| `503` | The Microsoft keys cannot be fetched from `jwks_uri` |

The errors are JSON, for example `{"error": "User not allowed"}`.

## Upgrade from versions without token authentication

Before, the API trusted the `email` field of the request, so anybody could import files into the personal series of
any user, or find out whether an email had an account. Now it needs the Teams SSO token. To upgrade an installation:

1. Check how the users are identified. The version 1 access tokens of the members of a tenant carry only the `upn`
   claim (`email` only for guests or when it is configured as optional claim; `preferred_username` only in
   version 2 tokens), and the previous middleware matched the users by the `mail` or `userPrincipalName` of
   Microsoft Graph. Before deploying, decode a real SSO token of a teacher (for example at jwt.ms) and compare its
   `upn` (or `email`) with the email of that user in PuMuKIT. If they differ, every teacher would get `403`: add
   the optional `email` claim to the access token in the App Registration (Token configuration, Add optional
   claim, Access, `email`).
2. Deploy a version of the PuMuKIT Teams app (middleware) that sends the token in `Authorization: Bearer`.
   The previous versions, which do not, get `401` from the new bundle.
3. Give the **Access the Teams API** permission to the permission profiles of the users that import recordings,
   for example the one of the teachers. Before, the permission existed but it was not checked; users without it get
   `403`.
4. Create `config/packages/pumukit_teams.yaml` with `client_id` and the `tenants` of the institution, as in
   [Installation](#installation), **first**, and then, in the same deployment and without clearing the cache in
   between, update the bundle with `composer update teltek/pumukit-teams-bundle --with-dependencies`, which also
   installs `firebase/php-jwt` and `symfony/http-client`. The `auto-scripts` of PuMuKIT 5 run `cache:clear` after
   `composer update`, and that `cache:clear` fails if the file does not exist yet, because the new bundle does not
   start without it. Do not clear the cache between the two steps either: the previous versions of the bundle reject
   these options.
