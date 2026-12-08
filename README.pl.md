# Laravel Cloudflare

Klient [Cloudflare API v4](https://developers.cloudflare.com/api/) dla Laravela: strefy i ich ustawienia, rekordy DNS
(także batch, import i eksport BIND), czyszczenie cache, SSL/TLS, reguły WAF, reguły dostępu IP, trasy Workers oraz
reguła walidacji Turnstile, middleware zaufanych proxy z buforowaną listą adresów Cloudflare i komenda
`cloudflare:purge`. Obsługuje dowolną liczbę kont Cloudflare.

[English documentation](README.md)

## Możliwości

- Wiele nazwanych połączeń (po jednym na konto Cloudflare) oraz `Cloudflare::using([...])` dla tokenów z bazy danych
- Token API (`Authorization: Bearer`) albo starszy Global API Key (`X-Auth-Email` + `X-Auth-Key`)
- Strefy wskazywane przez ID, nazwę (`'example.com'`, rozwiązywaną raz) albo domyślne `zone_id` połączenia
- Zasoby: `zones`, `dns`, `cache`, `ssl`, `rulesets`, `accessRules`, `pageRules`, `workerRoutes` oraz `ips()`,
  `verifyToken()`, `accounts()` i ogólne `api()` / `request()` dla pozostałych endpointów
- Automatyczne stronicowanie list; typowane, niezmienne DTO (`Zone`, `DnsRecord`, `IpRanges`, `TurnstileResult`)
- Błędy z koperty odpowiedzi kończą się wyjątkiem z kodami Cloudflare (`hasErrorCode(81057)`); HTTP 429 to
  `RateLimitException` z `retryAfter()`
- Operacje zapisu nigdy nie są ponawiane automatycznie
- **Turnstile**: reguła `new Turnstile(action: 'login')` albo `'turnstile'`, fasada `Turnstile::verify()`, komunikaty
  po angielsku i po polsku
- **Zaufane proxy**: middleware `TrustCloudflareProxies` z buforowaną listą `/ips` i zapasowymi listami
- `php artisan cloudflare:purge` i `php artisan cloudflare:ips --refresh`
- PHP 8.3+, Laravel 12 i 13, PHPStan level 8

## Instalacja

```bash
composer require beziworld/laravel-cloudflare
php artisan vendor:publish --tag=cloudflare-config   # opcjonalnie
php artisan vendor:publish --tag=cloudflare-lang     # opcjonalnie, własne tłumaczenia
```

```dotenv
CLOUDFLARE_API_TOKEN=twoj-token-api           # My Profile > API Tokens, ograniczony do potrzebnych stref
CLOUDFLARE_ACCOUNT_ID=01a7362d577a6c3019a474fd6f485823
CLOUDFLARE_ZONE_ID=023e105f4ecef8ad9ca31a8372d0c353     # opcjonalna domyślna strefa

TURNSTILE_SITE_KEY=0x4AAAAAAA...
TURNSTILE_SECRET_KEY=0x4AAAAAAA...
```

## Przykłady użycia

### Turnstile w formularzu

```php
use Beziworld\Cloudflare\Rules\Turnstile;

$request->validate([
    'email' => ['required', 'email'],
    'cf-turnstile-response' => ['required', new Turnstile(action: 'login')],
]);

// albo reguła tekstowa: 'turnstile', 'turnstile:login', 'turnstile:login,example.com'
```

Reguła przekazuje adres IP odwiedzającego i odrzuca formularz, gdy Siteverify jest niedostępne. W testach używaj
oficjalnych kluczy testowych: `1x0000000000000000000000000000000AA` (zawsze sukces),
`2x0000000000000000000000000000000AA` (zawsze błąd), `3x0000000000000000000000000000000AA` (`timeout-or-duplicate`).

### Prawdziwy adres IP odwiedzającego za Cloudflare

```php
// bootstrap/app.php
->withMiddleware(function (Middleware $middleware): void {
    $middleware->replace(TrustProxies::class, TrustCloudflareProxies::class);
})

// routes/console.php
Schedule::command('cloudflare:ips --refresh')->daily();
```

`$request->ip()` zwraca adres z `X-Forwarded-For` tylko wtedy, gdy żądanie naprawdę przyszło z adresu Cloudflare.
Gdy API jest niedostępne, pakiet używa ostatnio pobranej listy albo listy dołączonej do pakietu.

### Czyszczenie cache

```php
use Beziworld\Cloudflare\Facades\Cloudflare;

Cloudflare::cache()->purgeEverything('example.com');
Cloudflare::cache()->purgeUrls('example.com', [route('produkty.show', $produkt)]);
Cloudflare::cache()->purgeTags(null, ['produkt-' . $produkt->id]);
```

```bash
php artisan cloudflare:purge example.com --everything --force
php artisan cloudflare:purge --url=https://example.com/ --tag=home
```

### Rekordy DNS

```php
$dns = Cloudflare::dns();

$rekord = $dns->add('example.com', 'A', 'sklep', '192.0.2.10', proxied: true);
$dns->add('example.com', 'MX', 'example.com', 'mail.example.com', priority: 10);
$dns->patch('example.com', $rekord->id, ['content' => '192.0.2.11']);
$dns->delete('example.com', $rekord->id);

file_put_contents('example.com.zone', $dns->export('example.com'));
```

### Nowa domena klienta

```php
$strefa = Cloudflare::zones()->create('sklep-klienta.pl');
$strefa->nameServers;                      // serwery nazw do ustawienia u rejestratora

Cloudflare::ssl()->setMode($strefa->id, 'strict');
Cloudflare::ssl()->alwaysUseHttps($strefa->id);
```

### Bezpieczeństwo

```php
Cloudflare::rulesets()->addCustomRule('example.com', '(http.request.uri.path contains "/wp-login.php")', 'block');
Cloudflare::accessRules()->block('198.51.100.23', 'Atak na /login', zone: 'example.com');
Cloudflare::accessRules()->allow('203.0.113.7', 'Biuro');
```

### Wiele kont Cloudflare

```php
Cloudflare::connection('agencja')->zones()->list();

Cloudflare::using(['token' => decrypt($klient->cloudflare_token), 'zone_id' => $klient->zone_id])
    ->cache()->purgeEverything();
```

## Testy w aplikacji

`Cloudflare::fake()` podmienia odpowiedzi Cloudflare na przygotowane dla każdego skonfigurowanego połączenia (oraz
Turnstile Siteverify), więc w testach działa prawdziwy klient i obiekty danych, bez połączenia z siecią. Asercje
widzą tylko zapytania wysłane do Cloudflare.

```php
use Beziworld\Cloudflare\Facades\Cloudflare;

Cloudflare::fake();                                                  // strefy, rekordy DNS, purge, weryfikacja tokenu, IP
Cloudflare::fake(['user/tokens/verify' => ['status' => 'disabled']]); // nadpisanie dowolnego endpointu (pole "result")

Cloudflare::assertCachePurged();
Cloudflare::assertDnsRecordCreated(fn (array $body) => $body['name'] === 'shop');
Cloudflare::assertSentCount(2);
Cloudflare::assertNothingSent();
```

## Niezawodność i diagnostyka

- **Ponawianie:** zapytania odczytu (GET i HEAD) są ponawiane po błędach połączenia, HTTP 429 i 5xx z rosnącym
  opóźnieniem (`CLOUDFLARE_RETRY_ATTEMPTS=3`, `CLOUDFLARE_RETRY_SLEEP=200` ms, `1` wyłącza; połączenie może mieć
  własną tablicę `retry`). Zapisy (czyszczenie cache, zmiany DNS, dodanie strefy) nigdy nie są powtarzane
  automatycznie, bo API nie ma kluczy idempotencji. Tokeny Turnstile nie są weryfikowane ponownie.
- **Logi:** `CLOUDFLARE_LOG_CHANNEL` wskazuje kanał logów, do którego trafia metoda, URL, status i czas każdego
  zapytania. Treść, nagłówki i dane dostępowe nigdy nie są logowane.
- **Sprawdzenie połączenia:** `php artisan cloudflare:ping [połączenie]` weryfikuje dane dostępowe zapytaniem tylko
  do odczytu (`GET /user/tokens/verify` dla tokenu, `GET /user` dla Global API Key).
- **About:** `php artisan about` pokazuje liczbę połączeń, domyślne połączenie, obecność jego danych dostępowych
  i klucza Turnstile oraz kanał logów.

## Wyjątki

Wszystkie dziedziczą po `CloudflareException`:

| Wyjątek | Kiedy |
|---|---|
| `AuthenticationException` | Błędny, źle sformatowany lub niewystarczający token albo klucz (HTTP 401, kody 1000, 6003, 9103, 10000, ...), bez ponowień |
| `RateLimitException` | HTTP 429; `retryAfter()` zwraca sugerowany czas oczekiwania; odczyty są najpierw ponawiane, zapisy nigdy |
| `ApiException` | `"success": false`, nieoczekiwana odpowiedź lub błąd połączenia (`errors()`, `hasErrorCode()`, `payload()`) |
| `InvalidConfiguration` | Nieznane połączenie, brak tokenu, ID konta, strefy lub klucza Turnstile, nieznana nazwa strefy |

## Uwagi

- Globalny limit API to 1200 żądań na pięć minut na użytkownika i 200 żądań na sekundę na adres IP.
- Czyszczenie po URL, tagach, hostach i prefiksach idzie paczkami po 30; po błędzie kolejne paczki nie są wysyłane.
- R2 i analityka GraphQL są poza zakresem pakietu.

## Rozwój

```bash
composer install
composer ci   # pint --test, phpstan (level 8), pest
```

## Autor

Pakiet tworzy i rozwija **Kamil Ćwiertnia**, [beziworld.eu](https://beziworld.eu).

- E-mail: [biuro@beziworld.eu](mailto:biuro@beziworld.eu)
- Zgłoszenia błędów: [GitHub issues](https://github.com/beziworld/laravel-cloudflare/issues)
- Podatności bezpieczeństwa: [SECURITY.md](SECURITY.md)

Potrzebujesz automatyzacji DNS, wdrożenia Cloudflare dla klientów albo projektu w Laravelu? Zapraszam do kontaktu
przez [beziworld.eu](https://beziworld.eu).

## Licencja

MIT. Pakiet nie jest powiązany z Cloudflare, Inc. ani przez nią wspierany. Cloudflare i Turnstile są znakami
towarowymi Cloudflare, Inc.
