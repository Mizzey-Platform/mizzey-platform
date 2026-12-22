# Tasks: shipping through Bosta

**Spec**: [spec.md](spec.md) | **Plan**: [plan.md](plan.md)

- [x] T001 `Carrier`, `BostaCarrier`: the carrier layer over the official plugin (AC-3)
- [x] T002 `CarrierStatus`: the mapping table, review, returned to origin, tracking into the shipment (AC-3 to AC-5)
- [x] T003 `CodReconciliation`: collected, remitted, the unremitted list (AC-6)
- [x] T004 `DeliveryEstimate`: an estimate per rate and language (AC-2)
- [x] T005 `t81-bosta` and mutation evidence (AC-1 to AC-6)
- [ ] T006 Staging: the plugin installed, a mock webhook for each case, both languages (DOD-04)
  - Note (20 December 2026, I-08 settled, D-47): the default legend is built (`CarrierStatus::DEFAULT_MAP`,
    `stateFor`) and covered in `t81-bosta` (the whole default table, the codes left to staff, a saved table
    winning, and the sequences: 47 then 20, 24 or 45, 46 then 45 held then reviewed, a second 47, 46 then 104, staff
    ahead of a late 24) and in `tools/tests/test_bosta_carrier_status.py`. On staging, with no table saved, send mock webhooks 21, 41, 45 (card and cash), 47 and 46, then 47 then 45 and 46 then 45, and
    check the screen shows the default as its starting values; 46 lands in review. Orders already in review on staging
    are applied again only on their next save, so after the deploy run `CarrierStatus::recheck()` once (for example
    `wp eval 'MizzeySite\Shipping\CarrierStatus::recheck();'`).
