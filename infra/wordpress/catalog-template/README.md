# Farida catalog import (English + Arabic)

The sheets the catalog importer reads (`infra/wordpress/tools/import-catalog.php`, W4 #229). One row per item with English and Arabic side by side; the Arabic goes into the fields of `farida-arabic.php`. Copy this folder outside the repository, fill it, and add an `images/` folder with the photos (real catalog data and photos are not committed).

Open the `.csv` files in **Google Sheets** (File → Import) or **Excel / Numbers**. When saving, keep the format **CSV UTF-8** (Google Sheets: File → Download → CSV), or the Arabic turns into question marks. Keep the first row (the column names) exactly as it is. Replace the example rows with your own.

Fill them in this order: categories, colors, products.

## categories.csv: one row per category

| Column | Required | What to write |
|---|---|---|
| `slug` | yes | Short English name with small letters and `-`, no spaces, e.g. `blenders`. Becomes the web address `/categories/blenders`. Unique, never change it later. |
| `parent_slug` | no | The `slug` of the parent category for a sub-category; empty for a top-level one. The parent must be on an earlier row. |
| `name_en`, `name_ar` | yes | The name shown in the shop. |
| `description_en`, `description_ar` | no | One or two sentences. |
| `image` | no | Photo file name in `images/`, e.g. `blenders.jpg`. |

## colors.csv: one row per color

| Column | Required | What to write |
|---|---|---|
| `name_en`, `name_ar` | yes | e.g. `Black` / `أسود`. |
| `hex` | yes | The swatch color, `#` + 6 characters, e.g. `#000000`. Find codes at https://htmlcolorcodes.com |

## products.csv: one row per product

| Column | Required | What to write |
|---|---|---|
| `sku` | yes | Your product code, unique, e.g. `BL-1001`. It links the English and Arabic versions and lets a later import **update** a product instead of duplicating it. Never reuse or change it. |
| `category_slugs` | yes | One or more category `slug`s, separated by commas, e.g. `blenders` or `blenders, small-appliances`. |
| `name_en`, `name_ar` | yes | Product name. |
| `short_description_en`, `short_description_ar` | no | One line shown near the price. |
| `description_en`, `description_ar` | no | The full description. Inside a cell you may use line breaks. |
| `regular_price` | yes | Price in EGP, digits only (no "EGP", no commas), e.g. `1500` or `1499.50`. |
| `sale_price` | no | Discounted price, lower than `regular_price`; empty when not on sale. |
| `stock` | yes | Number of units you have, e.g. `12`. `0` shows "out of stock". |
| `colors` | no | Color `name_en`s from colors.csv, separated by commas, e.g. `Black, Red`. |
| `images` | no | Photo file names in `images/`, separated by commas; the **first** is the main photo. e.g. `BL-1001-1.jpg, BL-1001-2.jpg` |
| `featured` | no | `yes` to show it among featured products, else `no`. |

## Photos

- Put every photo in the `images/` folder, with the exact file names used in the sheets (letters, digits, `-`; no spaces or Arabic in file names).
- JPG or PNG, square works best, at least 1000 × 1000 px, under 1 MB each.
- Naming tip: `<sku>-1.jpg`, `<sku>-2.jpg`, …

## Run

Local staging (`infra/woo-staging`):

```
docker compose --profile tools run --rm -v /path/to/catalog:/catalog:ro wpcli wp eval-file /farida-tools/import-catalog.php /catalog dry-run
docker compose --profile tools run --rm -v /path/to/catalog:/catalog:ro wpcli wp eval-file /farida-tools/import-catalog.php /catalog
```

Production (Coolify), from the server: copy the folder into the wordpress container, then run the importer there:

```
docker cp catalog <wordpress container>:/tmp/catalog
docker exec <wordpress container> farida-import-catalog /tmp/catalog --dry-run
docker exec <wordpress container> farida-import-catalog /tmp/catalog
```

Every row is checked first; on any problem nothing is written and each problem is listed with its sheet and line. It can be run again after edits: categories are matched by `slug`, colors by `name_en`, products by `sku`; photos are uploaded once per file name.
