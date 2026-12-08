# Changelog

## 0.5.0 (2026-12-08)
Changes since 0.4.0 (2026-11-07). All items were tested in the LD-DEV test shop.

**Configurator (storefront)**
- Layouts "Compact", "Guided", "Simple" and "Tiles" (one question per step, price on each tile), selectable per product
  profile and material; tiles show prices per choice (`alternatives`)
- Holes (patterns, ISO 273 diameters, edge distance, count per motif from Proba, order block without a count)
- Repeat order (`repeatOf`, order number + position), notice for duplicate configurations
- Start format per calculation, "from" price on the product, SEO summary, pictograms, faster loading

**Calculation**
- Own sale tiers per customer group (preliminary) and the "trade = reseller + %" assistant
- Logistics share, shipping class and pickup
- Margin guard: target margin 30 % / minimum margin 25 % as settings, overridable per calculation; margin traffic light
  on materials, tier steps and options; warning on save; sale price suggestion with bulk action; align tier steps;
  floor for customer group prices (switchable, off for now)
- Test calculator with purchase price, contribution and margin (purchase-price permission only)

**Interfaces for other plugins**
- Payload `ldMensura.print`, `ldMensura.hints`, shipping class, cut-off default
- Vocabulary provider for Opus, supplier and material codes from LieferLotse (loosely coupled)

**Assortment import** (`mensura:import:xlsx`)
- Import from the Excel template with dry run; option rules, features, shipping class, cleanup (`mensura:import:cleanup`)
- Empty cells change nothing; positions no longer shift with partial files
- New columns: calculation rounding and limits, price factor, customer group surcharge, purchase/sale tiers per material
  and calculation, option values (EN name, badges, allowance, availability, image, supplier code), hole settings

**Administration**
- Admin design 1.8.2 (shared design of the Lohndruckerei plugins), gap list, key figures in header cards
