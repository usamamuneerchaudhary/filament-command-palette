## What and why

## Checklist

- [ ] One change only
- [ ] A test fails without this change (required for anything touching authorization)
- [ ] `composer format`, `composer analyse` and `composer test` pass
- [ ] Text a user will read uses translation keys, and colours use CSS custom properties
- [ ] Interface changes work with the keyboard alone
- [ ] `slipway.php` and `.github/workflows/slipway.yml` are in sync, if either changed
- [ ] `CHANGELOG.md` and the README are updated if behaviour or configuration changed
