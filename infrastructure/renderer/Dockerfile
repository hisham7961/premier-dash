# The browser of the research and its way out: two containers of this one image.
#
# Node speaks to the browser over a pipe and has no package of anybody else in it. Nothing of the
# application is copied in, and nothing of it is reachable from here: infrastructure/docker-compose.prod.yml
# says who is on which network.
FROM node:22-bookworm-slim

RUN apt-get update \
    && apt-get install -y --no-install-recommends chromium fonts-noto-core tini \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /srv
COPY addresses.mjs browser.mjs closed.mjs gate.mjs server.mjs way.mjs ./

USER node
ENTRYPOINT ["tini", "--"]
CMD ["node", "server.mjs"]
