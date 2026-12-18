-- One picture per item (file name in data/uploads/items, NULL = none).
ALTER TABLE items ADD COLUMN picture TEXT;
