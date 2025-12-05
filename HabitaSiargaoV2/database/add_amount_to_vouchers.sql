-- Add amount column to vouchers table
ALTER TABLE vouchers
ADD COLUMN amount DECIMAL(10,2) NULL AFTER discount_percent;

-- Update existing vouchers to have amount based on 30% of booking's downpayment
UPDATE vouchers v
JOIN bookings b ON v.booking_id = b.id
SET v.amount = b.downpayment_amount * 0.3
WHERE v.amount IS NULL;
