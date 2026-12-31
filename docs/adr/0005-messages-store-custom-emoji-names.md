# Messages store a Custom Emoji's name, not its id

A Custom Emoji in a Message is written and stored as its name between colons (`:party_parrot:`), and the client replaces it with the image if the Instance has a Custom Emoji of that name. The body stays plain, readable text wherever it appears without images: browser notifications, the data export, search and the database. The price is that a Custom Emoji can't be renamed, because every Message using it would fall back to text. To change its name or image, an Administrator deletes it and uploads it again.

## Considered Options

- **Store an id in the body** (such as `<:party_parrot:42>`): rejected; it allows renaming, but every place that shows or searches a body as text would have to translate it first.
- **Rewrite stored Messages on renaming**: rejected; it changes what Members wrote, over the whole history, for a rare correction.

## Consequences

- Deleting a Custom Emoji leaves its name as text in old Messages. A new one with the same name appears in them again, with the new image.
- Text that happened to read `:name:` before the Custom Emoji existed turns into the image as well.
