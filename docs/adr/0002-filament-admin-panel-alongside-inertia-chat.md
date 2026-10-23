# Filament Admin Panel alongside an Inertia + Vue chat client

The chat client is built with Inertia 3 and Vue 3, while the Admin Panel is built with Filament v5 (Livewire 4). The project deliberately runs two UI stacks that share no components. The Admin Panel is a large back-office surface (Settings forms, role and Member management, moderation queues) where Filament's tables and forms save a lot of work, whereas the chat client needs fine-grained client-side interactivity that Livewire handles poorly. Do not "unify" them without revisiting this trade-off.

## Consequences

- Moderation inside the chat (e.g. deleting a message, timing out someone) lives in the Vue client; instance-wide administration lives in Filament.
- Both stacks must authorise against the same permission model.
