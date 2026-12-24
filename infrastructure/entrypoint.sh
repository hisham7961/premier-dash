#!/bin/sh
# Runs before every role in the image.
#
# Config and route caches are built here rather than in the Dockerfile because they capture
# the environment, and the environment is not known at build time.
#
# The migration is NOT here any more. It used to run in this script under `if [ "$1" = "php-fpm" ]`,
# which kept the four containers from racing each other for the lock but did nothing to make
# `worker` and `scheduler` wait for it: all three roles started together and two of them began
# reading a schema the release had not yet changed. A step inside one container's entrypoint is
# not something another container can wait on. It is the `migrate` service in
# docker-compose.prod.yml now, which php, worker and scheduler each depend on with
# `service_completed_successfully`.
set -e

php artisan config:cache
php artisan route:cache
php artisan view:cache

# There is no `storage:link` here. No stored file has an address of its own: each is handed out by the
# application, to whoever may have it. The user this runs as may not write beside the pages either, so the
# link could never be made, and every start left an error in the list of errors instead.

exec "$@"
