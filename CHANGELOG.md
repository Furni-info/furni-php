# Changelog

## 1.0.0-beta.1

First public release.

- Deprecation notices: read `deprecation()` on a result or response.
- Exceptions and their dumps no longer carry credentials: a server that repeats the key it was sent in an error text does not put it in the message, the problem or `print_r()`. `response()` keeps exactly what was received.
