# Network

Who a WordPress request is from: the visitor's real IP, their country, their
language, their browser or bot, where they came from, and the email address
they gave -- and the web server the site runs on.

## What it does

Every one of those arrives in something the visitor controls. A forwarding
header is anyone's to send, so reading `X-Forwarded-For` without asking who
connected lets a visitor pick their own IP -- and with it every rate limit,
ban and fraud score keyed on one. `CF-IPCountry` sent straight to the origin
picks a country. A referrer can be a `javascript:` URL, a user agent can be
2,000 characters of padding, and `dave+shop@gmail.com` is the same customer
as `d.a.v.e@gmail.com`.

This reads each of them the careful way, once, so the add form, the checkout
and the log all get the same answer -- and keeps what a log needs without
keeping the person.

## Features

* Get the visitor's real IP, believing a forwarding header only from a proxy you named
* Match an address against ranges however they were typed: `/24`, `203.0.113.*`, `a-b`
* Get the visitor's country from Cloudflare, CloudFront, Fastly, BunnyCDN or a GeoIP module, refusing a spoofed header
* Tell a phone from a tablet, a crawler from an AI fetching a page for a person, a link preview from a visit
* File a visit under search, social, email, AI, paid, campaign, referral or direct -- even when the app sent no referrer
* Remember a visitor's first touch until they buy, without keeping anything about the person
* Ask the questions an email address raises: same person, role mailbox, typo, disposable `+tag`
* Keep a visit for a log as keyed hashes and a network, and block by IP, email or domain
* Serve the visitor's language from `Accept-Language`, or the one they picked
* Know the web server: nginx or Apache, its modules, X-Sendfile
* Build a client for a keyed third-party API with a cache, a failure memory and one way of reading answers
* Post to or get an address somebody typed in without it reaching inside the server's network

## Installation

```bash
composer require sugarcommerce/network
```

## Quick start

At checkout, note who placed the order without keeping the address itself:

```php
use SugarCommerce\Network\ClientIp;
use SugarCommerce\Network\Country;
use SugarCommerce\Network\IP;
use SugarCommerce\Network\Referrer;
use SugarCommerce\Network\Request;
use SugarCommerce\Network\TrustedProxies;

$ip     = ClientIp::resolve( null, TrustedProxies::cloudflare() );   // behind Cloudflare
$source = Referrer::from_request();

update_post_meta( $order_id, '_network', IP::anonymized_cidr( (string) $ip ) );  // "203.0.113.0/24"
update_post_meta( $order_id, '_country', Country::resolve() );                    // "GB", or ""
update_post_meta( $order_id, '_device', Request::describe() );                    // "Chrome 131 on macOS"
update_post_meta( $order_id, '_source', $source['label'] );                       // "Google search", "TikTok"
```

## The visitor's IP

`REMOTE_ADDR` is the proxy's address when there is a proxy, and a forwarding
header is attacker-controlled unless you know which proxy wrote it. Say what
the site is behind, and the header is read only when the connection came from
that, from the right-hand end, stepping over your own proxies:

```php
ClientIp::resolve();                                          // reached directly
ClientIp::resolve( null, TrustedProxies::cloudflare() );
ClientIp::resolve( null, TrustedProxies::local() );           // nginx or Caddy on this host
ClientIp::resolve( null, TrustedProxies::none()->and_also( [ '198.51.100.7' ] ) );
```

A settings screen that asks how the site is reached hands the answer to
`TrustedProxies::for_source()`: `direct`, `cloudflare`, `cloudflare_local`
(Cloudflare, then a proxy of your own on a private network), `local`, or
`balancer` (a load balancer at a public or changing address, its header
believed from any connection -- only where the site cannot be reached round
it). Anything else trusts nothing. A header typed into the screen is cleaned
and becomes the only one believed; Cloudflare's ranges and proxies of your own
with public addresses can be passed in as well:

```php
$trust = TrustedProxies::for_source( $setting );                                    // as the site is reached
$trust = TrustedProxies::for_source( 'balancer', $typed_header, null, [ '198.51.100.7' ] );
$ip    = ClientIp::resolve( null, $trust );
```

`TrustedProxies::labels()` is the choices for that screen, in plain words and translated -- "Directly (nothing in front
of this site)", "Through Cloudflare", "Through a load balancer from your host" -- keyed and ordered as the sources are.

`IP::get()` is the older call: it trusts Cloudflare and a local proxy at
once, and returns null for a private address unless `IP::get( true )`. It reads
`CF-Connecting-IP` only from Cloudflare's own addresses, then
`X-Forwarded-For`, then `X-Real-IP` and `Client-IP`. Its list can be set
site-wide with `define( 'SUGARCOMMERCE_TRUSTED_PROXIES', '203.0.113.5,198.51.100.0/24' )`
or the `sugarcommerce_trusted_proxies` filter, and `IP::trust()` hands that
list to anything else that should believe what it believes.

### Which way in: asking the request

An owner asked "how is this site reached?" often does not know.
`TrustedProxies::detect()` reads one request -- best their own, on the screen
that asks -- and says what it shows and which source fits:

```php
$seen = TrustedProxies::detect( Server::get(), null, [ 'X-Visitor-ASN' ] );

$seen->remote;        // "162.158.1.5", the address that connected
$seen->connection;    // "cloudflare", "loopback", "private" or "public"
$seen->headers;       // [ 'CF-Connecting-IP' => '81.2.69.160', 'CF-IPCountry' => 'GB', ... ]
$seen->source;        // "cloudflare", or '' when nothing fits for sure
$seen->reason;        // Detection::CLOUDFLARE -- a code, for words of your own
$seen->explain();     // "The connection came from Cloudflare (162.158.1.5)."
$seen->visitor;       // "81.2.69.160", the address the suggestion reads
```

The suggestion goes no further than the connecting address allows, because a
header is anybody's to send:

| The request | Suggests |
|---|---|
| From Cloudflare's addresses | `cloudflare` |
| From a private or loopback address, its `X-Forwarded-For` -- read from the right, past private addresses -- reached by Cloudflare | `cloudflare_local` |
| From a private address naming a visitor in `X-Forwarded-For` (or `X-Real-IP` / `True-Client-IP` alone: `$seen->header` names it) | `local` |
| From a public address that is not Cloudflare's, with no forwarding header and none of Cloudflare's | `direct` |
| A public address sending forwarding headers, Cloudflare's headers from anywhere but Cloudflare, a private address naming nobody, nothing readable | nothing, and `reason` says why |

`balancer` is never suggested: one request cannot show that the site is
unreachable round a public load balancer. Values are one line, 256 characters
at most; escape them to show them. The headers in `$also` are reported and
decide nothing.

## Addresses and ranges

```php
IP::canonical( '2001:DB8:0::1' );            // "2001:db8::1" -- one spelling to store
IP::block( '2001:db8:85a3:8d3::7348' );      // "2001:db8:85a3:8d3::" -- what to count a visitor by
Range::normalize( '203.0.113.77/24' );       // "203.0.113.0/24"
Range::normalize( '203.0.113.*' );           // "203.0.113.0/24"
Range::normalize( '2001:db8:*' );            // "2001:db8::/32" -- groups left off the end are stars
Range::normalize( '192.168.*' );             // "192.168.0.0/16" -- so are parts left off an IPv4 one
Range::normalize( '2001:db8::*' );           // "2001:db8::/112" -- "::" is noughts, as in an address
Range::contains_any( $rules, $ip );          // IPv4 and IPv6, any of the three forms
Range::prefix( $typed ) >= 8;                // refuse a rule that blocks a continent
IP::sanitize_pattern_list( $_POST['ips'] );  // one a line, or comma-separated
IP::is_match( $ip, $rules );                 // Range::contains_any() by its older name
```

`Range` is the library's one matcher: a prefix (`/24`), stars (`203.*.113.9`,
`2001:db8:*`) or from-to (`203.0.113.1-203.0.113.50`), in either family, an
address compared as an address whatever its spelling. `IP::is_match()`,
`is_in_range()`, `matches_wildcard()`, `is_valid_pattern()`,
`is_valid_range()` and `is_valid_wildcard()` keep their names and read with
it, so what a list matches and what its sanitiser keeps always agree.

`IP::block()` is what to count one visitor by -- failed sign-ins before a
lockout, requests before a limit. An IPv4 address is itself. An IPv6 visitor
is handed a /64 at the least and can send every request from a new address
in it, so a count kept by address never reaches two: the block is the /64.

`IP::is_private()` is PHP's reading. `IP::is_public()` is stricter: it refuses
carrier-grade NAT, the documentation blocks and multicast, and sees through
an IPv6 address that carries an IPv4 one -- `64:ff9b::7f00:1` is 127.0.0.1 on
any network with a NAT64 gateway. Use it for "public addresses only", such as
a webhook URL.

## Keeping an address without keeping the person

```php
IP::anonymize( '203.0.113.42' );             // "203.0.113.0"
IP::anonymize( '2001:db8:85a3:8d3:1319:8a2e:370:7348' ); // "2001:db8:85a3:8d3::" -- the /64, as core keeps
IP::anonymized_cidr( '2001:db8:85a3::1' );   // "2001:db8:85a3::/48" -- plainly a network
IP::hash( $ip, wp_salt( 'auth' ) );          // HMAC-SHA256: count visitors, store none
```

A visit for a download log or an audit trail, all at once -- two keyed hashes
to count with, and a country, device and network a person may see:

```php
use SugarCommerce\Network\Models\Visit;

$visit = Visit::capture( Visit::hmac( wp_salt( 'auth' ) ), TrustedProxies::cloudflare(), Visit::CLOUDFLARE_COUNTRY );

$wpdb->insert( $table, [ 'ip_hash' => $visit->ip_hash, 'ua_hash' => $visit->agent_hash ] + $visit->summary() );
// summary(): [ 'country' => 'IE', 'device' => 'Chrome 131 on macOS', 'network' => '203.0.113.0/24' ]
```

## Host names

```php
use SugarCommerce\Network\Host;

Host::normalize( 'https://Shop.Example.com/page' );   // "shop.example.com"; "" for an IP or one label
Host::is_within( 'a.example.com', 'example.com' );     // true; "evil-example.com" is not
Host::is_loopback( 'app.localhost:3000' );             // true; "localhost.evil.example" is not
Host::is_public( 'shop.local' );                       // false: no server elsewhere can reach it, by its name alone
Host::without_port( '[::1]:8080' );                    // "::1"
Host::parents( 'pat@mail.shady.example' );             // [ "mail.shady.example", "shady.example" ]
Host::suffixes( 'example.co.uk' );                     // [ "uk", "co.uk" ]
```

`Url` says what an address starts with: `Url::is_http( $value )`, `Url::has_scheme( 's3://bucket' )`,
`Url::scheme( 'mailto:pat@example.com' )` and `Url::without_scheme( $url )`, for showing one.

`is_within()` refuses a host a browser would not go to, such as
`evil.com\.example.com`, the classic way past a redirect allowlist.

## Cloudflare

```php
use SugarCommerce\Network\Cloudflare;

$cloudflare = new Cloudflare();      // believes Cloudflare's own addresses, nothing else

$cloudflare->is_tor();               // CF-IPCountry: T1
$cloudflare->ray_id();               // "8a1b2c3d4e5f6789-LHR", for a support ticket
$cloudflare->tls_version();          // "https", from CF-Visitor
```

Each returns nothing when the request did not come through Cloudflare, so a
visitor reaching the origin directly cannot set them.

Behind a proxy of your own as well, hand over both:
`new Cloudflare( TrustedProxies::for_source( 'cloudflare_local' ) )`. Your
proxy passes on every header it is sent, so Cloudflare's are believed only
when Cloudflare is who connected to it -- the nearest address in
`X-Forwarded-For` that is not local is one of Cloudflare's. That is
`TrustedProxies::came_through()`, and the country sources named for a CDN
ask it too.

## Country

```php
$country = Country::resolve();       // "GB", or "" when nothing answered

$result = Country::resolve_detailed();
$result->get_source();               // "cloudflare"
$result->get_confidence();           // "high"
```

The CDN headers are tried in order, each refused unless it is two letters
(`XX` and `T1` are not countries) and the CDN's signature header came with it.
Name the CDN's addresses to believe it only from them, and add your own
source:

```php
use SugarCommerce\Network\Country\Sources\Cloudflare;
use SugarCommerce\Network\Country\Sources\Header;

Country::set_sources( [ new Cloudflare( TrustedProxies::cloudflare() ) ] );
Country::prepend_source( new Header( 'X-Geo-Country', 'balancer', 'high', TrustedProxies::local() ) );
```

`visitor_country_sources` and `visitor_country_result` filter the chain and
the answer; `Country::use_prefix( 'myplugin' )` renames them
`myplugin_country_*`, so a bundled copy has filters of its own.

## Browsers, devices and bots

```php
Request::device_type();        // "mobile", "tablet", "desktop", "bot" -- a client hint wins
Request::is_ai_bot();          // GPTBot, ClaudeBot, PerplexityBot...
Request::is_ai_user_agent();   // ChatGPT-User: a person asked to see this page
Request::is_link_preview();    // WhatsApp drawing a card: not a visit, not a download
Request::in_app_browser();     // "TikTok", "Instagram"

Request::method();             // "POST": upper-case, GET when there is none
Request::is_post();            // whether a form was posted
Request::nonce();              // the posted _wpnonce, cleaned, for wp_verify_nonce()

UserAgent::parse( $agent );    // everything at once, from a string you pass
UserAgent::device_name( $agent ); // "iPhone", "Mac", "Windows": the device as its owner names it
UserAgent::clean( $agent );    // trimmed, capped at 512, null for nothing -- ready to store
ClientHints::windows_version(); // "Windows 11", which no user agent can say
```

The rules are the ones the JavaScript package `@flarecart/user-agent` uses,
so a string gets the same answer on both sides. Fine for analytics, never a
security boundary: user agents lie.

## Where they came from

```php
$source = Referrer::from_request();
// [ 'channel' => 'paid', 'source' => 'TikTok Ads', 'label' => 'TikTok Ads',
//   'click_id' => [ 'param' => 'ttclid', 'network' => 'TikTok Ads' ], 'internal' => false, ... ]
```

UTM tags beat a click ID, which beats the in-app browser, which beats the
referrer. The in-app browser is read from the request's agent, so a link
tapped in TikTok -- which sends no referrer -- is TikTok and not "direct".
`internal` is a referrer from the site itself or a payment page: keep the
source the visit already had.

```php
use SugarCommerce\Network\Referrer\Icons;
use SugarCommerce\Network\Referrer\Tracking;

Tracking::strip( $url );            // utm_*, fbclid, gclid off; WordPress's own "s" left alone
Referrer::safe_url( $referrer );    // http(s), valid UTF-8, nothing that breaks out of an href
Icons::url( $source['source'] );    // a brand mark for a report, or a plain picture
```

The tables are the JavaScript package `@flarecart/referrer`'s, so a visit is
filed the same way whichever side saw it.

## First-touch attribution

The visit that said where somebody came from is gone by the time they buy.
`FirstTouch` notes it in a cookie, and the cart or the order copies it:

```php
use SugarCommerce\Network\Referrer\FirstTouch;

$touch = new FirstTouch( [ 'prefix' => 'myplugin', 'in_app' => [ Request::class, 'in_app_browser' ] ] );
$touch->init();                                      // on template_redirect

$source = $touch->decode( $touch->stored() );        // [ 'source' => 'Google', 'medium' => 'search', ... ]
$meta   = $touch->to_metadata( $source, 'myplugin_' ); // onto a Stripe Checkout Session
```

Nothing about the person is kept: the referring host, the tags, the path, a
click ID by its name and never its value. Everything read back goes through
`clean()`.

## Cookies

```php
use SugarCommerce\Network\Cookie;

Cookie::set( 'myshop_cart', $token, 30 * DAY_IN_SECONDS );   // '' clears it
Cookie::set( 'myshop_has_cart', '1', 30 * DAY_IN_SECONDS, true ); // a marker script may read
```

Never readable by script -- but a marker asked for with the fourth
argument, a flag with no secret in it that a page served from a cache reads
to know whether there is anything to ask the server for -- `SameSite=Lax`
(a visitor coming back from a payment provider's domain keeps it; Strict
would drop it on that one journey), on `COOKIEPATH` and `COOKIE_DOMAIN`,
Secure on HTTPS -- and put in
`$_COOKIE` at once, slashed as WordPress hands cookies over, so what was
just made can be found again in the same request. After the body has begun
only `$_COOKIE` changes, without a warning. `Cookie::attributes()` is what
goes with the header. First-touch attribution sends its cookie this way.

## Email addresses

```php
use SugarCommerce\Network\Email;

$email = Email::parse( $_POST['email'] );            // null when not valid

$email->has_typo() && $email->suggested_email();     // "pat@gmial.com" -> "pat@gmail.com"
$email->equals_base( $existing );                    // the same customer with a +tag
$email->is_role_based();                             // info@, sales@
Email::mask( 'patricia@example.com' );               // "p••@example.com"
Email::clean( 'Jordan@EXAMPLE.COM' );                // "Jordan@example.com" -- the name's case is kept
```

`parse()` agrees with WordPress's `is_email()`, so an address already stored
reads back. At the door, where an address is about to be accepted, ask the
stricter question -- no dot at either end of the name or two in a row, a
top-level domain of letters, the RFC 5321 lengths:

```php
Email::is_valid( 'pat.@example.com' );               // false; is_email() says yes
```

`mask()` splits at the last `@` and hides how long the name is. For an admin
list that should look like what it hides, and show whatever is stored when
it is not an address:

```php
Email::mask( $email, keep: 2, show_length: true, keep_invalid: true );   // "ge••••@gmail.com", "nope"
```

## Blocklists

**Deprecated: use sugarcommerce/access-rules.** It does what `Blocklist`
does and what it left out -- ranges, providers with their subdomains,
endings, countries, usernames, browser signatures, always-allow, and the
guards on a rule that would shut everybody out -- over a store of your own.
A hashed address is its `ip` type's `fingerprint` setting, and `@domain`
alone is its `email_pattern` type. `Blocklist` stays, unchanged, until a
major version, and nothing in the SugarCommerce plugins uses it.

The rules without the storage, so the form that adds an entry and the check
that enforces it cannot drift apart:

```php
use SugarCommerce\Network\Blocklist;

$rules = new Blocklist( fn( string $ip ): string => IP::hash( $ip, wp_salt( 'auth' ) ) );

$rules->pattern( Blocklist::DOMAIN, ' @Spam.Example ' );   // "@spam.example"; "" when not valid

foreach ( $rules->keys( IP::get(), $email ) as $type => $pattern ) {   // ip, then email, then domain
	// SELECT reason FROM {$table} WHERE type = %s AND pattern = %s
}
```

## Languages

```php
use SugarCommerce\Network\AcceptLanguage;

AcceptLanguage::get_best_match( [ 'en', 'de', 'fr-CA' ], 'en' );   // de-AT is served by "de"
AcceptLanguage::pick( [ $_GET['lang'] ?? null, $_COOKIE['lang'] ?? null ], [ 'en', 'de' ], 'en' );
AcceptLanguage::is_rtl();                       // the visitor's first language reads right to left
AcceptLanguage::is_rtl_language( 'az-Arab' );   // true -- the script decides
AcceptLanguage::normalize( 'zh_hant_tw' );      // "zh-Hant-TW"
AcceptLanguage::endonym( 'pt-BR' );             // "Português (Brasil)", for a language picker
AcceptLanguage::get_primary( $saved_server );   // any reader, from a saved request
```

The header is the visitor's to write, so `q=0` is a refusal, a quality is
held to 0-1, what is not a language tag is dropped, and only the first
`AcceptLanguage::MAX_ENTRIES` (50) entries of the first
`AcceptLanguage::MAX_LENGTH` (1,000) bytes are read. An exact tag anywhere
in the header beats a base-language match.

`pick()` is for a site with a language picker: the visitor's own choice
beats the browser, and an array from `?lang[]=`, garbage or a language not
on offer is skipped. `get_common_languages()` and `get_base_languages()`
give a select's options (`$as_options` for `value`/`label` pairs); the list
is the same as conditions' `Options\Request::get_languages()`, and the two
should stay in step.

## The web server

```php
use SugarCommerce\Network\Server;

Server::software();                 // "nginx/1.27.0"
Server::is_nginx();                 // Flywheel, which Local runs, counts
Server::supports_htaccess();        // Apache with mod_rewrite seen
Server::has_xsendfile();            // Apache with mod_xsendfile; nginx when the filter says so
Server::port();                     // 1-65535, else 443 or 80
```

PHP's limits, the disk and whether this is the live site are
`sugarcommerce/site-health`'s `Server\Php`, `Server\Disk` and
`Server\Environment`: what a status check reports.

Every `Server` method takes the same optional `$server` as the rest of the
library. On nginx, `X-Accel-Redirect` needs an `internal` location PHP cannot
see, so say when it is set up:

```php
add_filter( 'sugarcommerce_nginx_xsendfile', '__return_true' );
```

Whether a request came through Cloudflare is `( new Cloudflare() )->is_active()`,
which asks who connected rather than trusting a header anyone can send.

The largest upload WordPress will take is core's `wp_max_upload_size()`, and
its folder for temporary files `get_temp_dir()`: both honour the site's own
settings (`upload_size_limit`, `WP_TEMP_DIR`), so the library has no copy.

## Asking a third-party API

`Remote\Service` is the base for a client of a keyed API -- an IP reputation
service, a geocoder. It is the one copy `sugarcommerce/ip-lookup` and
`sugarcommerce/geocoding` build their providers on: the key, a transient
cache in front of every question, a short memory of what just failed (so an
API that is down or out of quota costs one visitor a timeout, not every
visitor), and reading the HTTP API's answer.

```php
use SugarCommerce\Network\Models\Remote\Response;
use SugarCommerce\Network\Remote\Service;

final class Acme extends Service {
    protected const ID          = 'acme';      // cache keys and error codes: acme_http_error
    protected const NAME        = 'Acme';      // error messages
    protected const CACHE_GROUP = 'lookups';   // keys start lookups_acme_; default "remote"
    protected const CACHE_TTL   = DAY_IN_SECONDS;

    public function check( string $ip ): AcmeAnswer|WP_Error {
        if ( ! self::is_lookupable( $ip ) ) {  // public internet only: anything else costs a request for nothing
            return $this->invalid_ip( $ip );
        }

        $data = $this->remember( $ip, fn() => $this->json( $this->request( 'GET', 'https://api.acme.test/' . $ip ) ) );

        return is_wp_error( $data ) ? $data : new AcmeAnswer( $data );
    }
}

final class AcmeAnswer extends Response {}    // get(), to_array(), $answer->field

$acme = new Acme( $key, [ 'cache_ttl' => HOUR_IN_SECONDS, 'failure_ttl' => 60, 'cache' => true ] );
$acme->clear_cache( '8.8.8.8' );   // one answer
$acme->clear_cache();              // every answer this service kept
```

A question asked while somebody waits -- a checkout -- caps every request
with `'timeout' => 3` (`set_timeout()`): a ceiling, so a request that asks
for less keeps its own, and 0, the default, leaves each request its own
(15 seconds unless it says).

A client that writes as well as reads -- a payment gateway's -- skips the
cache (`'cache' => false`) and reads each answer with `reply()`: the JSON of
a 2xx (`[]` for a 204), or a `{ID}_failed` error whose message is what the
API said ("Acme said: The amount is too high.") and whose data holds the
`status` and whatever `explain()` picks out of the error body. `explain()`
reads `message`, `detail` or `error_description` unless the service says
otherwise; `Service::detail( $error, 'field' )` reads one thing back.

```php
protected function explain( array $data ): array {
    return [ (string) ( $data['detail'] ?? '' ), [ 'field' => (string) ( $data['field'] ?? '' ) ] ];
}
```

Answers are keyed by the question and the API key, so two accounts never
share one. Clearing everything starts a new generation of keys, so it works
with a persistent object cache too, where the transients are not in the
options table to be found by name.

`Referrer\Icons` finds its pictures' URL with `SugarCommerce\Plugin\Assets`,
the family's one asset resolver.

## Asking an address somebody typed in

`Remote\SafeUrl` is the family's one guard for a request to an address a site
owner typed in -- a webhook endpoint, a licence store, a storage endpoint.
The server can reach `169.254.169.254` (the cloud's credentials), `10.x` and
loopback; nobody else can, so an unguarded address field lets anyone who can
fill it in ask there.

```php
use SugarCommerce\Network\Remote\SafeUrl;

$safe = new SafeUrl();                               // http or https, public addresses only
$safe = new SafeUrl( https_only: true );             // a licence store
$safe = new SafeUrl( allow_private: true );          // MinIO on the LAN, a development setup
$safe = new SafeUrl( https_only: true, own_host: true ); // a store that may be this site

$why      = $safe->refuse( $url );                   // null when it may be asked; a reason for a log otherwise
$why      = $safe->malformed( $url );                // the same, without DNS: what a settings screen says on save
$response = $safe->post( $url, [ 'body' => $json ] );
$response = $safe->get( $url, [], 2 );               // follow up to two redirects, each checked again
$response = $safe->request( 'PUT', $url, [ 'body' => $bytes ] ); // any other method: an S3-compatible store

SafeUrl::is_metadata_host( '169.254.169.254:80' );   // true: no DNS, for a host typed on its own
```

Before every request, and every redirect hop:

* http or https (https only when asked), no username or password, and a plain host -- nothing two parsers read differently, no `%2e`, no raw Unicode, no `2852039166` or `0xa9fea9fe`.
* Every address the name resolves to, A and AAAA, must be public (`IP::is_public()`): one private answer among public ones is a rebinding attempt.
* A metadata service, link-local, `0.0.0.0/8` and `::` are refused whatever is allowed -- by name, literal, or an IPv6 address carrying one.
* The connection is pinned to the address that was checked (curl's `CURLOPT_RESOLVE`), so a second DNS answer cannot move it.
* No redirects unless asked for -- and then a method other than GET and POST follows only a 307 or 308, which keep it.

`allow_private`, `own_host` and core's `http_request_host_is_external` filter
each let a private address through; none of them reaches a metadata or
link-local address. A request goes out through core's `wp_safe_remote_*()`,
or the plain call when private addresses are allowed (core's would refuse them).

### Fetching a file from a link

`Remote\Download` is core's download_url() held to the same guard: every
request and redirect through `SafeUrl`, the body streamed to a temporary file
and cut off one byte past the limit, an error page or an empty answer
refused. It hands back the file and what it said about itself; whether the
name or the type is acceptable is the caller's call.

```php
use SugarCommerce\Network\Remote\Download;
use SugarCommerce\Network\Remote\SafeUrl;

$fetched = ( new Download( max_bytes: 50 * MB_IN_BYTES ) )->fetch( $url );
$fetched = ( new Download( new SafeUrl( own_host: true ), max_bytes: 5 * MB_IN_BYTES ) )->fetch( $url ); // this site's own files too

if ( is_wp_error( $fetched ) ) {
	return $fetched; // download_refused, download_failed, download_status, download_too_large, download_empty -- in words for whoever gave the link; the guard's reason in the data, for a log
}

[ 'path' => $temp, 'name' => $name, 'type' => $type, 'size' => $bytes ] = $fetched; // the file is yours to move or delete
Download::name( $url, $content_disposition );   // the name alone: RFC 6266's UTF-8 form first, never a path
```

## Layout

Each service a consumer calls is at the top of `src/`. Folders hold what belongs
to one of them: `Country/` (the sources a country is read from), `Email/` (the
address's parts and the lists it is checked against), `Referrer/` (the source
tables, first-touch attribution and icons), `Remote/` (the base for a
third-party API client, and the guard for an address somebody typed in) and `UserAgent/` (the agent tables). A class with more
than one job keeps one trait per job in `src/Traits/<Class>/`: `IP`,
`Referrer`, `UserAgent`, `AcceptLanguage` and `TrustedProxies` (`detect()`). `Models/` holds the data shapes and
nothing that does work: a `Visit`, a `Country/Result`, a `Detection` and the base
`Remote/Response` a client's answers extend.

## Security

* A forwarding header is believed only from a proxy you named, read from the right, so a visitor cannot pick their own IP.
* `CF-Connecting-IP` is believed only from Cloudflare's own addresses; a proxy of your own passes on whatever the visitor sent.
* `TrustedProxies::for_source()` trusts nothing for a setting it does not know, and nothing at all for `direct`, whatever header or proxies come with it.
* `TrustedProxies::detect()` never suggests a way in on a header's word alone: a public address that is not Cloudflare's and sends forwarding or Cloudflare headers gets no suggestion, and only the right-hand end of `X-Forwarded-For` -- what the site's own proxy wrote -- can show Cloudflare.
* `IP::is_public()` refuses private, loopback, link-local, carrier NAT, documentation, multicast and reserved blocks in both families, and an IPv6 address carrying an IPv4 one (mapped, SIIT, NAT64, 6to4) by the address it carries -- the check webhook and API URLs are held to.
* A country header counts only from the CDN's addresses when you name them, and only shaped as a country.
* A referrer that is not http(s), not UTF-8 or over 2,048 characters is no referrer; one kept is percent-encoded so it cannot break out of a link.
* UTM tags are cut to letters, digits and a little punctuation, 60 characters, and a click ID's value is never kept.
* A first-touch cookie is size-capped, checked as JSON before it is decoded, cleaned field by field on every read, and never readable by script; every cookie `Cookie::set()` sends is HttpOnly and SameSite=Lax, but a marker asked for with `$script` (no secret in it), which a cached page's script reads.
* A user agent is capped at 512 characters and `Accept-Language` at 1,000 bytes and 50 entries before any pattern runs.
* `Remote\SafeUrl` refuses an address that resolves anywhere private (every A and AAAA answer), pins the connection to the checked address, re-checks every redirect, and never reaches a metadata service or link-local address whatever is allowed.
* A domain longer than DNS allows is no domain, so taking an address's domain apart costs nothing however long it is.
* A blocked domain matches with or without a trailing dot.
* An address is hashed with a key, never a plain hash, and the key is refused when empty.
* An API key is part of every cache key, so two accounts never share an answer.

## Requirements

* PHP 8.3 or later
* WordPress 7.2 or later
* `sugarcommerce/plugin`, for the source icons' URL
* `sugarcommerce/support`, for the site's host (`own_host`)

## License

GPL-2.0-or-later
