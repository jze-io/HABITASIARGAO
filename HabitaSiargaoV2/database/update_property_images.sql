-- Add property_images table
CREATE TABLE IF NOT EXISTS property_images (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    property_id INT UNSIGNED NOT NULL,
    image_path VARCHAR(255) NOT NULL,
    is_primary TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (property_id) REFERENCES properties(id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- Add index for better performance
CREATE INDEX idx_property_images_property_id ON property_images(property_id);

-- Migrate existing single image to the new table (if any)
INSERT INTO property_images (property_id, image_path, is_primary)
SELECT id, image_url, 1 
FROM properties 
WHERE image_url IS NOT NULL AND image_url != '';

-- Drop the old image_url column after migration (optional, uncomment if you want to remove it)
-- ALTER TABLE properties DROP COLUMN image_url;
