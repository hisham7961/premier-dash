# The workforce center on a server: bringing it in, and what changes

For whoever runs the server. It begins at a running installation of the release with the strategic center (`d52fdb57`, called V5 here) and adds what this release (V6) brings.
The general steps, with every command for Docker and for a host, are in [../UPGRADE.md](../UPGRADE.md); what an upgrade does, how long it takes, the ways back and what was rehearsed are in
[PERFORMANCE_MIGRATION_DEPLOYMENT_ROLLBACK.md](PERFORMANCE_MIGRATION_DEPLOYMENT_ROLLBACK.md); everything after the upgrade is in [OPERATORS_GUIDE.md](OPERATORS_GUIDE.md).
With Docker, `compose` below stands for `docker compose -f infrastructure/docker-compose.prod.yml --env-file .env.prod`, and `php artisan …` is run as `compose exec php php artisan …`.

## 1. Bringing it in

1. A backup, and the drill that proves it: `scripts/backup.sh`, then `scripts/restore.sh <file>`. Its last line has to say "Restore verified".
2. `premier:upgrade --dry-run` says what would be done and changes nothing.
3. `premier:upgrade` does it. V6 asks for nothing more than V5: no setting has to be added, no service has to be started, and no word of `.env.prod` changes its meaning.
4. Look at the workers: `php artisan horizon:supervisors` names `supervisor-workforce` beside the ones you know. It takes up to 3 processes of 512 MB in the container `worker`.
5. `php artisan premier:health` says how the platform is, the looks of the clock over the workforce among it.

From V4 it is the same way in one step. What V5 brought then comes with it: read [../v5/UPGRADE.md](../v5/UPGRADE.md) as well.

**Nothing happens by itself afterwards.** The center is off, no permission of it is given to anybody but the owner, no employee is there, and nothing is paid. Law, strategy, finance and
the rest work as before. Turning it on is a decision of its own: [OPERATORS_GUIDE.md](OPERATORS_GUIDE.md) §1.

## 2. What is different for whoever runs the server

| | |
|---|---|
| Containers | None is new |
| Lanes | `workforce`, with a supervisor of its own |
| Commands of the clock | Ten that begin with "premier:workforce-". While the center is off they come and go within a second and do nothing |
| Settings | Eleven, all with a value of their own: OPERATORS_GUIDE §7 |
| Outside addresses | None. A model, a public source and Odoo are reached the way they were |
| Backups | The same command. It takes the center with everything else |
| The key `APP_KEY` | The same. The center keeps no secret of its own |
| Telephones | The app of V5 goes on working with this server. The new one shows the center where the server has it on, so bring the server first |

## 3. If it does not go through

`premier:upgrade` stops before it changes anything where something it needs is missing, and says what. Where a migration stops, everything before it is done and the one that stopped left nothing behind:
put right what it names and run the command again. The older release can be started again at any moment meanwhile, by the first of the ways below.

## 4. Going back

1. Stop who writes: `compose stop nginx worker scheduler`.
2. `compose run --rm --no-deps php php artisan premier:before-older-release --write`. For V4 with `--to=v4` behind it.
3. The code and the images of V5, as [../RUNBOOK.md](../RUNBOOK.md) §2 says from its first step on.

V5 then works as before and shows nothing of the center. Nothing of it is lost: when V6 comes again, `premier:upgrade` brings everything back.
The other two ways, and what each loses: [PERFORMANCE_MIGRATION_DEPLOYMENT_ROLLBACK.md](PERFORMANCE_MIGRATION_DEPLOYMENT_ROLLBACK.md) §3.
