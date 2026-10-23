# One Instance is one community

Unlike Discord, where one deployment hosts many "servers", each self-hosted Instance is exactly one community. Nothing in the data model is scoped by a community id; roles, channels and Settings apply to the whole Instance. We chose this because it keeps the data model and the Admin Panel flat, and because self-hosters run one installation per community anyway. Reversing it later means adding a community scope to nearly every table, permission check and Setting.

## Considered Options

- **Many communities per Instance (Discord model)**: rejected; it splits the Admin Panel into instance-wide and per-community settings and doubles the permission model for little benefit to a self-hoster.
