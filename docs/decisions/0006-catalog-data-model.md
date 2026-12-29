# ADR 0006: Catalog Data Model and V1 Rules

- Status: Accepted
- Date: 2026-12-29

## Context

The V1 application needs a maintainable product catalog while keeping stock ownership in the Inventory module. Product variants, tags, and advanced pricing are not required for the initial release.

## Decision

### Categories

- Use a `categories` table with BIGINT identity, nullable self-referencing `parent_id`, `name` (VARCHAR 150), globally unique `slug` (VARCHAR 180), `is_active`, timestamps, and soft deletes.
- Support unlimited hierarchy depth. Names may repeat.
- Generate slugs from names on creation; allow manual editing. Renaming does not regenerate a slug.
- Slugs remain unique across soft-deleted categories and become reusable only after force deletion.
- A child can only be created or moved under an active, non-deleted parent. Prevent self-parenting and cycles.
- Soft delete and force delete are both blocked while any products or child categories are associated, including soft-deleted rows. Foreign keys use RESTRICT.
- Restore only when the parent, if present, is active and not soft-deleted. Restoring a parent does not restore descendants.
- Customer visibility requires the category and every ancestor to be active and not soft-deleted.

### Products

- Use a `products` table with BIGINT identity, required category FK, name (VARCHAR 180), globally unique slug (VARCHAR 200), unique SKU (VARCHAR 100), nullable unique barcode (VARCHAR 64), optional brand (VARCHAR 100) and description, price DECIMAL(12,2), nullable cost DECIMAL(12,2), status VARCHAR(20), featured flag, optional SEO fields, timestamps, and soft deletes.
- Product variants and tags are out of scope. Products are sold by the piece with integer quantities.
- Use one USD sale price and one optional cost. No customer- or warehouse-specific price rules.
- Brand is plain text; no brands table in V1.
- Status values are `draft`, `active`, and `inactive`, represented by a PHP backed enum.
- Price must be non-negative; cost must be null or non-negative. Active products require price greater than zero; draft/inactive products may have zero price.
- Slug is generated on creation and manually editable; name changes do not regenerate it. Slug, SKU, and non-null barcode remain unique across soft-deleted rows. Changed SKU/barcode values are released for reuse. Do not add an identifier-history table.
- Product has one category. Stock and availability are owned by Inventory, not Catalog. Product may be active with zero stock.
- Customer visibility requires active, non-deleted product and active, non-deleted category ancestry.

### Product Images

- Use a `product_images` table with BIGINT identity, product FK, Storage path, optional alt text, unsigned sort order, primary flag, and timestamps.
- Products may have zero or multiple images. If images exist, exactly one must be primary.
- A stored generated nullable `primary_product_id` and unique index enforce at most one primary image per product. The application maintains exactly one primary when images exist.
- On primary image deletion, promote the remaining image with the lowest sort order, then lowest ID.
- Image reorder and primary switching are transactional.
- Soft-deleting a product preserves image records/files. Force deletion removes image records and files only after DB commit; use a queued cleanup/outbox if stronger retry guarantees are required.
- Do not let force deletion bypass future Inventory/Orders references or remove required business history.

### Application Model Layer

- Keep Eloquent models in `App\Modules\Catalog\Models`.
- Use `SoftDeletes` on Category and Product; ProductImage has ordinary deletion.
- Use Eloquent relationships: Category parent/children/products, Product category/images, ProductImage product.
- Cast `is_active`, `is_featured`, and image flags to booleans; cast image `sort_order` to integer; cast prices/cost to fixed decimal strings with two places.
- Use `ProductStatus` backed enum for product status.
- Keep generated columns out of mass-assignable attributes.

## Consequences

- MySQL constraints protect key invariants even if application code has defects.
- Category deletion and hierarchy operations require explicit application services, including checks against soft-deleted associations and cycle detection.
- Filesystem cleanup cannot be part of the relational transaction; post-commit cleanup needs failure handling.
- Catalog remains independent from inventory quantities and order history.
- Search and index strategy should be validated against actual query patterns; substring search may need FULLTEXT or another strategy later.

## Implementation Notes

The initial Catalog migrations and Eloquent models/relationships have been implemented. Feature tests currently cover Category relationships, Product status enum casting, and ProductImage relationships/casts. Service-layer rules and API behavior remain future work.
