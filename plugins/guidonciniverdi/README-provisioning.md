# Riconciliazione provisioning

Il plugin registra `gv_iscrizione_id` come meta intero e a valore singolo per
utenti e post standard. Il valore e' l'ID stabile dell'iscrizione nel
Gestionale. La scrittura REST del meta e la consultazione dell'endpoint sono
consentite solo a un utente che possiede entrambe le capability `create_users`
ed `edit_others_posts`; le squadriglie con ruolo `author` non sono autorizzate.

Endpoint:

```text
GET /wp-json/guidonciniverdi/v1/provisioning/<iscrizione_id>
```

Risposta senza associazioni:

```json
{"user":null,"post":null}
```

Risposta con entrambe le risorse:

```json
{
  "user":{"id":123,"username":"username"},
  "post":{"id":456,"author":123,"link":"https://example.test/..."}
}
```

Il matching usa esclusivamente il valore esatto del meta stabile. Due utenti o
due post associati alla stessa iscrizione producono una risposta HTTP `409`;
non viene scelta automaticamente una delle risorse duplicate.

Il test `tests/test-provisioning.php` usa `WP_UnitTestCase` e va eseguito nel
WordPress test suite del progetto quando disponibile. Verifica autenticazione,
risultati assente/singolo, contratto minimo e conflitti per duplicati.

