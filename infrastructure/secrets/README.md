# Key files

`docker-compose.prod.yml` mounts this directory into the application's containers at `/run/premier`, read-only.
Nothing in it is committed but this note.

| File | What it is |
|---|---|
| `fcm-service-account.json` | The push service's account, downloaded from Firebase. `docs/NOTIFICATIONS.md` §6. |

The application runs as user 82 in the image. A key that user cannot read is a key that is not there:

```bash
sudo chown 82:82 infrastructure/secrets/fcm-service-account.json
sudo chmod 400 infrastructure/secrets/fcm-service-account.json
```
