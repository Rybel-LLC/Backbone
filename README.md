# Backbone

The semi-internal utilities framework for Rybel LLC. 

__No guarantees of correctness or interoperability is made.__

## Functionality

### Helper.php

`Helper.php` abstracts away the SQL query functionality to ensure that all queries follow the best practices

  - All input is sanitized
  - Logging is performed
  - Errors are handled
  - Removes unnecessary array nesting when `LIMIT 1` is used

### LogHelper.php

`LogHelper.php` abstracts away the logging functionality from the rest of the application to ensure it is consistent across applications

### page.php

Classes to handle the rendering of PHP content while abstracting away headers, footers, success acknowledgement and error presentment.

### PageMetrics.php

`Helper` starts a request-scoped `PageMetrics` recorder automatically, and multiple helpers in one request share it so only one metric is emitted. For requests that can be denied before any helper is constructed, start it once in the application's common bootstrap before authentication checks using `PageMetrics::forRequest($config, $config['type'])`. A shutdown handler records elapsed server-side PHP time from request start (not browser rendering or network time).

Metrics include the normalized request path (without query strings), request type, authenticated and blocked flags, whether the `debug=true` cookie is set, and elapsed milliseconds. CloudWatch receives `PageLoadCount` and `PageLoadDuration` metrics in the `Rybel/Backbone/PageLoads` namespace, dimensioned by application, page, request type, auth state, blocked state, and DEBUG-cookie state. Usernames, IP addresses, and query-string values are not included.
For routes whose path contains resource IDs or other variable segments, pass a stable route template as the optional third constructor argument (for example, `/users/:id`) to keep CloudWatch dimensions bounded.

Metric output selection follows the helper logging configuration: `logLocal` selects the local PHP error log, otherwise metrics go to CloudWatch. `metricsLocal` can override that choice without changing the log destination. Set it once in the common bootstrap (for example, `$config['metricsLocal'] = devEnv();`) so local development does not send metrics to AWS. In Kennesaw, the shared `init.php` can also infer the request type from the script's `api`, `cron`, or `public` directory, then start the recorder before auth checks.

```php
$config['metricsLocal'] = devEnv();
$scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME']);
$config['type'] = preg_match('#(?:^|/)api(?:/|$)#', $scriptName)
    ? LogStream::api
    : (preg_match('#(?:^|/)cron(?:/|$)#', $scriptName) ? LogStream::cron : LogStream::console);
$pageMetrics = Rybel\backbone\PageMetrics::forRequest($config, $config['type']);
$authHelper = new Rybel\cm_framework\AuthenticationHelper();
$authenticated = $authHelper->isLoggedIn();
$pageMetrics->setAuthenticated($authenticated);

if (!$authenticated) {
    $pageMetrics->markBlocked();
    header("Location: index.php");
    die();
}
```

This is a shared-bootstrap setup, not per-page metrics configuration. Set `metricsLocal` there for development if local log behavior differs; otherwise the existing `logLocal` setting controls metrics output. Call `markBlocked()` at access-denial checks because an application may redirect denied console requests instead of returning HTTP 401/403. `finish()` is optional; the shutdown handler publishes once at request end.

### AuthHelper
Abstract class to handle authentication of a user

#### SamlAuthHelper
Implementation of `AuthHelper` for SAML. Pick a page (usually `index.php`) that will process all SAML requests and call `processSamlInput()`.

##### SSO
To trigger the login workflow, redirect the user to your processing page with `?sso`.
##### ACS
The SAML server should respond to the login workflow to your processing page with `?acs`.
##### SLO
To trigger the logout workflow, redirect the user to your processing page with `?slo`.
##### SLS
The SAML sever should respond to the logout workflow to your processing page with `?sls`.
##### SMD
The SAML server should use your processing page with `?smd` as the entity ID.