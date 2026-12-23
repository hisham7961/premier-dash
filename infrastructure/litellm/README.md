# The model gateway

Premier talks to exactly one thing when it talks to a language model: a
[LiteLLM](https://github.com/BerriAI/litellm) proxy of its own, bound to loopback and
published to nothing. Provider keys live inside it. The application holds one virtual key for
it and never sees a provider credential — which is the point of putting a gateway there at
all: a key that is not in the application cannot leak out of the application.

It is **optional**. Both compose files put it behind the `ai` profile, so the ordinary

```
docker compose -f infrastructure/docker-compose.prod.yml --env-file .env.prod up -d
```

starts the dashboard and nothing else. The gateway starts only when it is asked for:

```
docker compose -f infrastructure/docker-compose.prod.yml --env-file .env.prod --profile ai up -d
```

With the gateway stopped, absent or broken, every business screen still works and the AI
reports itself unavailable. That is a requirement, not a side effect.

The three settings below are filled in all the same. Compose reads the whole file first, and refuses
every command while one of them is empty.

## The image is pinned by digest

```
ghcr.io/berriai/litellm:v1.83.14-stable.patch.3@sha256:f12d528d4a05add56cb09e54c5126088f2edc6bdf3a2f943bcd3a32b08769da2
```

`v1.83.14-stable.patch.3` is the newest release LiteLLM themselves mark `-stable`. The tag is
there to be read; the digest is what decides, because a tag can be moved and a digest cannot.

That digest is an **OCI image index**, measured — `application/vnd.oci.image.index.v1+json`,
covering `linux/amd64` and `linux/arm64` — not a single platform's manifest. Pinning one
platform's digest instead would make the file work on one machine and fail on the next.

## Three environment variables, none of them in Git

| Variable | What it is |
|---|---|
| `LITELLM_MASTER_KEY` | The gateway's administrative key. Starts `sk-`. **Never** given to the application for inference, never to a browser, never to a handset: Premier uses a virtual key minted with it. Rotatable. |
| `LITELLM_SALT_KEY` | Encrypts provider credentials in the gateway's database. |
| `LITELLM_DB_PASSWORD` | The password for the gateway's own Postgres. |

**Set `LITELLM_SALT_KEY` before adding the first provider, and back it up.** Losing it loses
every stored provider credential — there is no recovery and no in-place rotation. If it is
left unset, LiteLLM encrypts with the master key instead, and rotating the master key then
destroys those credentials; setting it explicitly is what keeps the master key rotatable.

All three are named by the gateway's own two services in
`infrastructure/docker-compose.prod.yml` and by nothing else. That is a change: until this
cycle the production file carried a blanket `env_file: [../.env.prod]` on the anchor shared by
php, the worker and the scheduler, so every one of the three variables above sat in the
environment of three web-facing processes — the master key that mints virtual keys and reads
back provider credentials among them. The table said "never given to the application" while
the compose file gave it to the application. `docker compose config` is what settles the
question, and the `deployment` job in CI now asks it on every pull request:

```
docker compose -f infrastructure/docker-compose.prod.yml --env-file .env.prod --profile ai config
```

Read `services.php.environment` in the output. None of the three belongs there.

## Two containers, one private network

`litellm-db` is a Postgres of its own. It publishes no port, sits on the `ai` network alone,
and holds the gateway's keys, model definitions and spend records. It shares nothing with the
business database: a compromise of one is not a compromise of the other, and the AI's own
bookkeeping cannot grow into the dashboard's schema.

In production the gateway publishes no port either. `php`, `worker` and `scheduler` join the
`ai` network and reach it as `http://litellm:4000`. Nothing outside Docker can.

In development the gateway publishes `127.0.0.1:4000` — **literally that address**, not
`0.0.0.0`, which would put a box full of provider keys on every interface the machine has.
The application's own outbound guard refuses anything but a literal loopback address, so this
is the one binding it will accept.

## The health check uses Python, not curl

Measured, in the Hub's deployment of the same image: there is no `curl`, no `wget` and no
`nc` anywhere in the image's layers. `/usr/bin/python3` is there, with `urllib` in its
standard library, so the check is

```
/usr/bin/python3 -c "import sys,urllib.request;sys.exit(0 if urllib.request.urlopen('http://127.0.0.1:4000/health/liveliness',timeout=5).status==200 else 1)"
```

The absolute path avoids the application's virtualenv and does not depend on `PATH`.
`start_period` is generous because the first boot applies the gateway's own database
migrations before it listens.

## Setting it up

1. Generate the two keys and the database password on the server, into `.env.prod`
   (`chmod 600`), never into Git:

   ```
   printf 'LITELLM_MASTER_KEY=sk-%s\n' "$(openssl rand -hex 24)" >> .env.prod
   printf 'LITELLM_SALT_KEY=%s\n'      "$(openssl rand -hex 32)" >> .env.prod
   printf 'LITELLM_DB_PASSWORD=%s\n'   "$(openssl rand -hex 24)" >> .env.prod
   ```

2. Back up `LITELLM_SALT_KEY` somewhere outside the server.

3. Start the profile, wait for the health check, then mint a virtual key for Premier with the
   master key and save **that** — not the master key — in the AI Control Center.

4. Add providers in the gateway, then check the connection from the Control Center. A
   connection check proves the gateway answers; it does not prove a model will generate
   anything, and Premier keeps those two facts apart. Generation costs money, so it is tried
   only when the owner asks for it.
