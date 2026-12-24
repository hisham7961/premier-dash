# An Odoo inside your own network

For whoever runs the server, where the Odoo of a company has no address on the internet.

As shipped this is off, and an Odoo is only read at a public address. It stays off until somebody edits a
file on the server. No page, no permission and no route of the platform can turn it on.

If the Odoo can be given a public address with a certificate, do that instead. It is simpler, and nothing
below is needed.

---

## 1. What is opened, and what never is

One address, on one port, for one Odoo account, over https, with a certificate that is checked. Nothing else
on the platform can use it: official sources of law, web research, monitoring, sign-in, push and the gateway
of the models keep to public addresses, and a test for each says so (`OnlyOdooReachesInsideTest`).

These are never opened, whoever asks and whatever was approved:

- this server itself, every address of its own interfaces, and the machine its containers run on
- the addresses at which cloud servers are told their own secrets
- the platform's own database, cache, model gateway and scanner
- ports of databases, remote administration and container control
- anything beside the platform's containers, unless the server's file names that one address alone
- a whole network: a range holds at most 256 addresses, and an account still gets only those it named

A name is resolved again for every request. If it leads to any address that was not approved, nothing is sent.
Redirects are not followed.

## 2. Which of the two ways

| | When |
|---|---|
| **The gateway** (§5) | The server is somewhere else than Odoo: rented, in a data centre, at a cloud. This is the one to choose where you are unsure |
| **Directly** (§3) | The server stands in the same network as Odoo, or a network between them is already looked after by somebody |

Do not give the server a way into the whole office network so that it can reach one machine. A gateway beside
Odoo dials out, needs no open port in the office, and passes on six addresses of one Odoo.

## 3. The order

1. Give the Odoo a **fixed address**. An address handed out anew each week is refused the week it changes.
2. Give it a **full name** with a dot, like `erp.company.example`, that leads to this address from the server.
   A certificate is checked against that name. Use the company's name service, or `extra_hosts` in Compose for
   `php` and every worker that reads Odoo.
3. Give it a **certificate** for that name (§4).
4. In `infrastructure/.env.prod`, or `backend/.env` without Docker:

   ```
   ODOO_PRIVATE_NETWORK=true
   ODOO_PRIVATE_RANGES=10.20.30.15/32
   ```

   Several are separated by commas. A range that is too wide, or is not one that company networks are numbered
   from, counts for nothing, and the page says which and why. Start the containers again, because the settings
   are read when they start.
5. In Administration, Odoo, add the account with its address, then open **Odoo inside your own network** on it:
   ask, approve, test, open. Asking, approving and opening take a password and a code. Approving, testing and
   opening need the permission "Open a private Odoo address", which no role has until an owner gives it.
   Where two people can approve, whoever asked does not. A test counts for 24 hours and sends no key.
6. Install the API key and go on as with any other account.

**Docker numbers its own networks**, usually from `172.17.0.0/16` on and sometimes from `192.168.0.0/16`. Where
the company's network has the same numbers, a request stays on the server and reaches a container instead of
Odoo. The certificate is what notices. Give Docker other numbers in `/etc/docker/daemon.json`
(`default-address-pools`) before you go on.

## 4. A certificate of your own

An authority of your own takes a few minutes. Do this on a machine that is not the server, and keep
`authority.key` off every server:

```bash
openssl req -x509 -newkey rsa:3072 -nodes -days 3650 -keyout authority.key -out authority.pem \
  -subj "/CN=Company authority" -addext "keyUsage=critical,keyCertSign"

openssl req -newkey rsa:3072 -nodes -keyout odoo.key -out odoo.csr -subj "/CN=erp.company.example"
printf 'subjectAltName=DNS:erp.company.example\nbasicConstraints=CA:FALSE\n' > odoo.ext
openssl x509 -req -in odoo.csr -CA authority.pem -CAkey authority.key -CAcreateserial \
  -days 365 -extfile odoo.ext -out odoo.pem
```

`odoo.pem` and `odoo.key` go to the web server in front of Odoo. The contents of `authority.pem` are pasted on
the page when the address is asked for. Pasting `odoo.pem` instead pins exactly that certificate: stricter, and
it has to be asked for again each time the certificate is renewed. Never paste a `.key` file. The page refuses
it, and a key that was pasted somewhere should be replaced.

There is no setting that skips the check of a certificate.

## 5. The gateway

```
   the office                                   the server
 ┌────────────────────────────┐               ┌──────────────────────────────────────────────┐
 │ Odoo ◄─https─ connector ───┼── WireGuard ──┼─► odoo-gateway ◄─https─ php, worker-odoo     │
 │               dials out    │   one port    │   network odoo-private, no published port    │
 └────────────────────────────┘               │                                              │
                                              │   worker, scheduler: not on odoo-private     │
                                              └──────────────────────────────────────────────┘
```

**The connector** is a small machine beside Odoo. It opens a WireGuard tunnel to the server and forwards one
port to Odoo. The office opens no port. The tunnel carries one address each way:

```ini
# On the server: /etc/wireguard/odoo.conf             # On the connector: /etc/wireguard/odoo.conf
[Interface]                                           [Interface]
Address = 10.88.0.1/32                                Address = 10.88.0.2/32
ListenPort = 51820                                    PrivateKey = <made on the connector>
PrivateKey = <made on the server>
                                                      [Peer]
[Peer]                                                PublicKey = <of the server>
PublicKey = <of the connector>                        Endpoint = <public address of the server>:51820
AllowedIPs = 10.88.0.2/32                             AllowedIPs = 10.88.0.1/32
                                                      PersistentKeepalive = 25
```

On the connector, forward `10.88.0.2:443` to Odoo's own address and port, and let nothing else through the
tunnel. The two private keys never leave the machine they were made on.

**The gateway** is `infrastructure/docker-compose.private-odoo.yml` with the files beside it in
`infrastructure/odoo-gateway`. It is an example. Nothing starts it: it is in no deployment step, and its services
stand behind the profile `private-odoo`.

- It passes on `GET` and `POST` to `/json/2/…`, `/jsonrpc`, `/xmlrpc/2/common`, `/xmlrpc/2/object`, `/web/version`
  and `/web/webclient/version_info`. The pages of Odoo, its login and its database manager answer 404.
- It checks Odoo's certificate itself, and shows the platform one with Odoo's own name.
- It publishes no port, keeps no session and logs neither bodies nor queries.
- Only `php` and `worker-odoo` are on its network. `worker-odoo` runs the readings of Odoo and nothing else;
  `worker` runs everything but those. So research, legal monitoring and exports have no way to it on the network
  either, and not only in the code.

To set it up:

1. Put three files in `infrastructure/odoo-gateway/certificates`: `gateway.pem` and `gateway.key`, made as in §4
   for the name of Odoo, and `odoo-authority.pem`, the authority Odoo's own certificate is from.
2. In `infrastructure/.env.prod`:

   ```
   ODOO_GATEWAY_NAME=erp.company.example
   ODOO_GATEWAY_UPSTREAM=10.88.0.2:443
   ODOO_PRIVATE_NETWORK=true
   ODOO_PRIVATE_RANGES=172.31.250.2/32
   ```

   The last is the gateway, named alone. It stands beside the platform's containers, and only an address the
   file names alone is opened there.
3. Start it with both files, now and at every later release:

   ```bash
   docker compose -f infrastructure/docker-compose.prod.yml -f infrastructure/docker-compose.private-odoo.yml \
     --env-file infrastructure/.env.prod --profile private-odoo up -d
   ```

   Leaving the second file out later leaves the readings of Odoo with a worker that has no way to it. They fail
   and say so. Nothing goes elsewhere.
4. Go on with step 5 of §3. The page shows `172.31.250.2` as the address the account leads to.

For more than one Odoo inside, each gets its own gateway with its own name and address. Do not let one pass on to
several.

## 6. Closing it

| What | Who | When it holds |
|---|---|---|
| **Close now** on the page or on the phone | whoever may manage Odoo, without a password or a code | The next request. A page of records that is being read at that moment may still arrive |
| `ODOO_PRIVATE_NETWORK=false`, and the containers started again | whoever runs the server | Every account at once |
| `docker compose … stop odoo-gateway`, or the tunnel taken down | whoever runs the server | At once, whatever the platform thinks |

Changing the address of the account closes it as well. What was already copied stays. Every act is in the audit
log with the person, the host, the port and the addresses.

## 7. When it does not work

| The page says | Look at |
|---|---|
| This server finds no address for that name | §3 step 2, from inside the container: `docker compose … exec php getent hosts erp.company.example` |
| The address lies outside the ranges the server allows | `ODOO_PRIVATE_RANGES`, and whether the containers were started again |
| This address stands in the network of the platform's own services | Name it alone, with `/32`. If it should not be there, Docker's numbers and the company's are the same (§3) |
| The test found a certificate that is not trusted | Which certificate the server shows: `openssl s_client -connect ADDRESS:443 -servername erp.company.example` |
| Something answered, and it was not an Odoo | The port, or a container with the same number as Odoo |
| The name leads to another address than the one that was approved | Whether Odoo has a fixed address. Ask again with the new one if it is right |

## 8. What was tried, and what was not

The rules of the application, the certificates against a real TLS server, and the rules of the gateway in front of
a server that stood in for Odoo were tried. No tunnel to an office was, and no Odoo inside a real company network.
The test on the page is what shows that yours works.
