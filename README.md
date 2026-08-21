# guidonciniverdi

Questo repo contiene il codice del tema e del plugin Wordpress per il sito guidonciniverdi.it aperto al grande pubblico.

Il tema utilizza la tecnologia "a blocchi" Gutenberg di Wordpress, più Tailwind CSS (si veda questo post che spiega i perché di un approccio ibrido: ["Gutenberg Full Site Editing does not have to be full"](https://extendify.com/gutenberg-full-site-editing-does-not-have-to-be-full/)).

## Get started

Usiamo [docker-compose](https://docs.docker.com/compose/gettingstarted/) per semplificare la gestione dell'ambiente di sviluppo.
Ecco i tre comandi chiave:

```
docker-compose pull  # Ottieni le immagini dal registry docker
docker-compose run frontend npm install  # Scarica i pacchetti Node.js che servono per la compilazione dello stile
docker-compose up  # Carica l'ambiente di sviluppo: Wordpress + base dati + frontend + hot reloader
```
# WordPress tests

The dedicated test environment uses WordPress 7.0.4, PHP 8.3 and MariaDB 11.4.
It is isolated from the GV-TEST runtime and does not publish database ports.

Run the complete plugin suite with:

```bash
./tests/bin/test.sh
```

Pass PHPUnit options after the command, for example:

```bash
./tests/bin/test.sh --filter Guidoncini_Provisioning_REST_Test
./tests/bin/test.sh --filter test_endpoint_richiede_autenticazione_autorizzata
```

The provisioning test keeps its legacy `test-provisioning.php` filename. PHPUnit
9 discovers it through the configured test suite; use `--filter` for a targeted
run because direct file execution expects PHPUnit's modern filename convention.

The database container and network are removed after each run. Composer packages
and the pinned WordPress core/test suite are retained only in dedicated Docker
volumes as disposable caches.
