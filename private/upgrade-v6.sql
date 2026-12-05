ALTER TABLE offers ADD COLUMN review_status VARCHAR(12) NOT NULL DEFAULT 'approved';
ALTER TABLE offers ADD COLUMN review_reason VARCHAR(300) NOT NULL DEFAULT '';
CREATE VIEW published_offers AS
SELECT o.* FROM offers o JOIN sellers s ON s.id = o.seller_id
WHERE o.review_status = 'approved' AND s.verified = 1;
