# Furni fixtures

`furni*.json` here are served by `MockTransport::fixtures()` to the DX specs and the furni
contract tests (keyed by path and decoded query; see `MockTransport::fixtures()`).

- **From the frozen docs:** the shapes, and the schema 06 examples — `throne` (`Troon`,
  revision 61856, the revision timeline), `seaside_c26_chest` / resolve id 18277, `roombg_stars`
  and `rotating_roomdeal10`, `bazaar_c17_dyeblue` and its valuation, the categories and lines
  rows. Elided `"…"` values are filled with contract-valid values.
- **Fills** (contract-valid, not claims about the live catalogue): the other classnames and names
  (`xmas_c20_angel`, `val_c21_angelwings`, `rare_*` grid items, `xmas_c26_tree`, `hc_chr`),
  asset digests, ids, dates and scores.
- **Synthetic edge cases:** `furni.hc_chr.revisions.json` (a 450-revision history whose first
  page holds 200 rows, for phase-B fan-out), the known-empty and baseline-only answers, the
  `facts: null` and `directions: null` details, the two-page bundle membership, and
  `furni.search@q=t.json` (a 400 problem). Tests add further synthetic answers inline, named
  as such.

Classnames containing `*` are not used for relation fixtures: `*` cannot appear in a Windows file
name, and a missing fixture answers 404.

## Clothing, bundles, recipes and crackables

- **From the frozen docs:** the schema 07 clothing detail and part types (`clothing_harajukuhair`,
  palette 2, promo colour confidence 0.93), and the schema 08 examples for `rotating_roomdeal104`,
  the Verfemmer table (`bazaar_c17_colourbucket`) and `bazaar_c17_curtainblue`, and
  `seaside_c26_chest` / `hhistory_c24_goldtimecapsuleb`.
- **Fills:** `hair_f_braids`, the `rotating_roomdeal10` contents (3 distinct items holding 7
  copies), the red curtain and pillow recipes, `crafting_table_wood`, the second chest pack.
- **Synthetic edge cases:** the incomplete bundle and crackable valuations (an unpriced item, an
  unknown maximum), the second page of the Verfemmer table, the alternative curtain recipe at
  another table, and the unread table (`known_empty`, `recipes-not-read`). Tests add empty and
  data-less continuation pages inline.

## Contract examples

- **From the frozen schema 06 examples:** `furni.lines@hotel=nl` (`UA`, `alhambra`),
  `furni.lines.UA@hotel=nl` (`clothing_bffshirt`), `furni.categories` and
  `furni.throne.revisions.61856` (the revision detail with its `description` diff), so every
  operation has a validated example. `furni.categories` omits the example's `meta.page`: the
  contract forbids it on this operation (exception `furni.categories.meta-page`).

Every file here is validated against the published contract before a release.
