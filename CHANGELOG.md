# Changelog

## Unreleased

- `MarketStats::$trades24h`, `$trades7d`, `$creditVolume24h` and `$creditVolume7d` are now `?int`. Null means there is no data for that day (the boundary day, or every one of the seven), never zero; the answer is then also incomplete (`history-acquisition-unverified`). Code that treated them as `int` must handle null. `InsightFixtures` gains an `it` case with the four sums null. The V2 example's market-stats page says "not known" for a null sum.
- The V2 example's hotel page names every collection lane in words, including Deals, Trending, Trading volume and Price movers, instead of showing the raw dataset key.
- The example fansites build their picture URLs with `render()` on `/v1` and no longer use the retired `/v0` renderer. Their `images` setting defaults to `render`; the old value `furni-v0` now means `render`.

## 1.0.0-beta.1

First public release.

- Deprecation notices: read `deprecation()` on a result or response.
- Exceptions and their dumps no longer carry credentials: a server that repeats the key it was sent in an error text does not put it in the message, the problem or `print_r()`. `response()` keeps exactly what was received.
