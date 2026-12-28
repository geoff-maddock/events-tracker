### Laravel 13

- The site runs on Laravel 13, with Symfony 8 components, Tinker 3 and PHPUnit 12. Laravel 12 stops getting security fixes on February 24, 2027. PHP 8.4 is now the lowest version, which the calendar package already needed.
- Forms and counted clicks still always need their CSRF token. Laravel 13 would accept a browser's same-origin header instead.
- `symfony/dom-crawler` is a regular dependency: the outreach contact finder uses it in production.
