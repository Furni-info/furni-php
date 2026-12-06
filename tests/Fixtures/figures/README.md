# Figure fixtures

- `encoded*.json` and `decoded*.json` follow the frozen schemas 08 examples for
  `/figures/encode` and `/figures/{figure}`, with elided `"…"` values filled with contract-valid
  values. Only `clothing_harajukuhair` (set 3871) and the base head (180) come from the docs; the
  shirt and trousers entries are fills. None of these are claims about the live catalogue.
- `*.nl.json` are the same answers on a hotel context (`meta.hotel`, localized item names).
- `synthetic.*.json` are **synthetic** edge cases: unknown segments, a null gender, unresolved
  classnames, fewer hex colours than colour ids, and populated `price` heads.
