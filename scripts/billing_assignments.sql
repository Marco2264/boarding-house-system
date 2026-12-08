CREATE OR REPLACE SQL SECURITY INVOKER VIEW billing_assignments AS
SELECT a.*,
    COALESCE(a.temporary_from_room_id, IF(CURRENT_DATE < a.billing_switch_on,a.prior_billing_room_id,NULL),a.room_id) AS billed_room_id,
    IF(CURRENT_DATE < a.billing_switch_on,a.prior_monthly_rent,a.monthly_rent) AS billed_rent
FROM room_assignments a
