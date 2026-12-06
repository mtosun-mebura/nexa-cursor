---
name: admin-responsive
description: >-
  Makes every new or changed Nexa admin page responsive. Use when creating or
  editing an admin Blade page, settings screen, module view, card grid, or
  form in backend/resources/views/admin or a module Resources/views/admin.
  Delete actions on cards and blocks use a trash icon.
---

# Admin pages are responsive

Every admin page you create or change must stay usable on a phone (~390px) and on a wide desktop. Do not ship a layout that only works at one width.

## Read first

Follow the existing rules. Do not invent a second system.

- `.cursor/rules/admin-bewerk-formulier-responsive.mdc`
- `.cursor/rules/admin-datatable-responsive.mdc`
- `.cursor/rules/admin-card-body-padding.mdc`
- `.cursor/rules/admin-pagina-padding.mdc`
- `.cursor/rules/admin-select-inhoudsbreedte.mdc`
- NexaTaxi screens: `.cursor/rules/admin-nexa-taxi-responsive.mdc`

## Layout

- Page root: `kt-container-fixed min-w-0`.
- Side-by-side regions stack on a narrow screen and sit next to each other from about 960px.
- A board of cards is 1 column on a phone, 2 from about 720px, 3 from about 1200px. A card is only as wide as its column.
- Labels and button text wrap. Do not clip them with `nowrap`, `overflow: hidden`, or a fixed width that is shorter than the words.
- Do not depend on a Tailwind arbitrary class such as `lg:grid-cols-[18rem_minmax(0,1fr)]` in a module Blade. Those classes are often missing from the built CSS, so the columns fall back to full width. Use a small page `<style>` with normal CSS grid, or utilities that are already in `admin-responsive.css`.

## Verwijderen in blokken

Bij verwijderen in blokken altijd een prullenbak-icoon. Geen tekstknop “Verwijderen” of “Blok verwijderen” op de kaart zelf.

```html
<button type="button" class="kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-destructive" title="Blok verwijderen" aria-label="Blok verwijderen">
    <i class="ki-filled ki-trash" aria-hidden="true"></i>
</button>
```

De zichtbare tekst hoort in `title` en `aria-label`, zodat het icoon een naam houdt.

## Check

1. Narrow: columns stack, nothing runs off the screen, text is fully visible.
2. Wide: the intended columns sit next to each other, cards do not stretch across the whole page when they belong in a grid.
