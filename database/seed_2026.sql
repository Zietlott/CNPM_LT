-- FitZone sample data: 01/06/2026 - 31/12/2026
-- Run AFTER schema.sql and seed.sql. Demo credentials: Fitness@123
-- Contains 3 additional PT accounts, members in multiple membership states,
-- PT schedules spanning seven months, member sessions concentrated in Jul-Aug,
-- completed/cancelled bookings, booking payments, a refund, and future open slots.
USE fitness_center;
SET time_zone = '+00:00';
SET @pw = '$2b$10$L1gcpID6Ulvgu/YCF6NrcebAjj9k0xVcZC8l1k68NbSnZXdaZwjFW';

INSERT IGNORE INTO users (id,email,username,password_hash,full_name,phone,role,status) VALUES
(11,'pt.ha@fitness.local','pt_ha',@pw,'Nguyễn Minh Hà','0900000111','PT','Active'),
(12,'pt.phuc@fitness.local','pt_phuc',@pw,'Trần Gia Phúc','0900000112','PT','Active'),
(13,'pt.thao@fitness.local','pt_thao',@pw,'Lê Thu Thảo','0900000113','PT','Active'),
(14,'member.linh@fitness.local','member_linh',@pw,'Đặng Ngọc Linh','0900000141','Member','Active'),
(15,'member.quan@fitness.local','member_quan',@pw,'Phạm Minh Quân','0900000151','Member','Active'),
(16,'member.ngan@fitness.local','member_ngan',@pw,'Võ Bảo Ngân','0900000161','Member','Active'),
(17,'member.khoi@fitness.local','member_khoi',@pw,'Nguyễn Anh Khôi','0900000171','Member','Active');

INSERT IGNORE INTO pt_profiles (user_id,specialty,bio,experience_years,hourly_rate,approval_status,accepting_bookings,date_of_birth,gender) VALUES
(11,'Giảm mỡ, HIIT, thể lực nền','Tập trung xây dựng thói quen vận động, giảm mỡ và cải thiện sức bền theo lộ trình cá nhân.',5,280000,'Approved',1,'1994-04-18','Female'),
(12,'Tăng cơ, Strength Training','Huấn luyện sức mạnh, kỹ thuật compound và chương trình tăng cơ phù hợp từng cấp độ.',7,320000,'Approved',1,'1991-09-07','Male'),
(13,'Yoga, Mobility, phục hồi vận động','Hướng dẫn yoga, cải thiện độ linh hoạt và vận động an toàn cho người mới.',4,260000,'Approved',1,'1996-12-11','Female');

INSERT IGNORE INTO member_profiles (user_id,date_of_birth,gender,address,emergency_contact) VALUES
(14,'2001-02-12','Female','Quận 3, TP.HCM','Đặng Văn Sơn - 0901111114'),
(15,'1997-06-20','Male','Quận Bình Thạnh, TP.HCM','Phạm Thu Hà - 0901111115'),
(16,'1999-10-05','Female','TP. Thủ Đức, TP.HCM','Võ Minh Đức - 0901111116'),
(17,'2002-01-29','Male','Quận 7, TP.HCM','Nguyễn Thị Mai - 0901111117');

-- Membership state coverage: active on 03/12, pending payment, expired, no membership.
INSERT IGNORE INTO memberships (id,member_id,plan_id,plan_name_snapshot,price_snapshot,duration_days_snapshot,start_date,end_date,status,created_at) VALUES
(101,14,2,'Gói 3 tháng',1350000,90,'2026-10-01','2026-12-29','Active','2026-10-01 03:00:00'),
(102,15,1,'Gói 1 tháng',500000,30,NULL,NULL,'PendingPayment','2026-12-02 03:00:00'),
(103,16,3,'Gói 6 tháng',2500000,180,'2026-06-01','2026-11-27','Expired','2026-06-01 03:00:00'),
(104,14,2,'Gói 3 tháng',1350000,60,'2026-07-01','2026-08-29','Expired','2026-07-01 03:00:00');
INSERT IGNORE INTO payments (id,member_id,membership_id,amount,status,transaction_code,paid_at) VALUES
(101,14,101,1350000,'Success','FZ26-MEM-001','2026-10-01 03:00:00'),
(102,15,102,500000,'Pending',NULL,NULL),
(103,16,103,2500000,'Success','FZ26-MEM-003','2026-06-01 03:00:00'),
(104,14,104,1350000,'Success','FZ26-MEM-004','2026-07-01 03:00:00');
INSERT IGNORE INTO membership_status_history (membership_id,old_status,new_status,reason,changed_by) VALUES
(101,'PendingPayment','Active','Thanh toán thành công - dữ liệu mẫu 2026',NULL),
(102,NULL,'PendingPayment','Đăng ký gói - chờ thanh toán',15),
(103,'PendingPayment','Active','Thanh toán thành công - dữ liệu mẫu 2026',NULL),
(103,'Active','Expired','Gói hết hạn ngày 27/11/2026',NULL),
(104,'PendingPayment','Active','Thanh toán thành công - dữ liệu mẫu 2026',NULL),
(104,'Active','Expired','Gói hội viên kết thúc ngày 29/08/2026',NULL);

-- Generate work slots for all six PT from 01/06 to 31/12/2026.
-- Local Vietnam time: 07:00, 09:00, 17:00; stored in UTC (00:00, 02:00, 10:00).
DROP PROCEDURE IF EXISTS seed_fitzone_2026;
DELIMITER //
CREATE PROCEDURE seed_fitzone_2026()
BEGIN
  DECLARE d DATE DEFAULT '2026-06-01';
  DECLARE pt BIGINT UNSIGNED;
  DECLARE i INT DEFAULT 0;
  DECLARE slot_hour INT;
  DECLARE booking_id BIGINT UNSIGNED DEFAULT 1001;
  DECLARE member_id BIGINT UNSIGNED;
  DECLARE member_membership BIGINT UNSIGNED;
  DECLARE selected_pt BIGINT UNSIGNED;
  DECLARE selected_schedule BIGINT UNSIGNED;
  DECLARE booking_status VARCHAR(20);
  DECLARE payment_id BIGINT UNSIGNED;

  WHILE d <= '2026-12-31' DO
    -- 3 recurring workdays per week, full seven-month coverage.
    IF DAYOFWEEK(d) IN (2,4,6) THEN
      SET i = 0;
      WHILE i < 6 DO
        SET pt = CASE i WHEN 0 THEN 4 WHEN 1 THEN 5 WHEN 2 THEN 6 WHEN 3 THEN 11 WHEN 4 THEN 12 ELSE 13 END;
        SET slot_hour = 0;
        WHILE slot_hour < 3 DO
          INSERT IGNORE INTO schedules (pt_id,start_at,end_at,status)
          VALUES (pt,
            TIMESTAMP(d, CASE slot_hour WHEN 0 THEN '00:00:00' WHEN 1 THEN '02:00:00' ELSE '10:00:00' END),
            TIMESTAMP(d, CASE slot_hour WHEN 0 THEN '01:00:00' WHEN 1 THEN '03:00:00' ELSE '11:00:00' END),
            'Open');
          SET slot_hour = slot_hour + 1;
        END WHILE;
        SET i = i + 1;
      END WHILE;
    END IF;
    SET d = DATE_ADD(d, INTERVAL 1 DAY);
  END WHILE;

  -- Member sessions are deliberately concentrated in July and August.
  -- Mix completed and cancelled sessions; the remaining schedules stay open.
  SET d = '2026-07-01';
  WHILE d <= '2026-08-31' DO
    IF DAYOFWEEK(d) IN (2,4,6) AND MOD(DAYOFYEAR(d),2) = 0 THEN
      SET selected_pt = CASE MOD(DAYOFYEAR(d),3) WHEN 0 THEN 11 WHEN 1 THEN 12 ELSE 13 END;
      SET member_id = CASE WHEN MOD(DAYOFYEAR(d),6) = 0 THEN 14 ELSE 16 END;
      SET member_membership = CASE member_id WHEN 14 THEN 104 ELSE 103 END;
      SELECT id INTO selected_schedule FROM schedules
       WHERE pt_id = selected_pt AND start_at = TIMESTAMP(d,'00:00:00') LIMIT 1;
      SET booking_status = CASE WHEN MOD(DAYOFYEAR(d),4) = 0 THEN 'Cancelled' ELSE 'Completed' END;
      INSERT IGNORE INTO bookings (id,member_id,pt_id,schedule_id,membership_id,start_at,end_at,duration_minutes,fee_snapshot,note,status,cancelled_by,cancel_reason)
      VALUES (booking_id,member_id,selected_pt,selected_schedule,member_membership,
        TIMESTAMP(d,'00:00:00'),TIMESTAMP(d,'01:00:00'),60,
        CASE selected_pt WHEN 11 THEN 280000 WHEN 12 THEN 320000 ELSE 260000 END,
        'Buổi tập mẫu theo lịch sử tháng 07-08/2026',booking_status,
        CASE WHEN booking_status='Cancelled' THEN member_id ELSE NULL END,
        CASE WHEN booking_status='Cancelled' THEN 'Hội viên bận, hủy buổi tập mẫu' ELSE NULL END);
      SET payment_id = booking_id;
      INSERT IGNORE INTO payments (id,member_id,booking_id,amount,status,transaction_code,paid_at)
      SELECT payment_id,member_id,booking_id,
        CASE selected_pt WHEN 11 THEN 280000 WHEN 12 THEN 320000 ELSE 260000 END,
        'Success',CONCAT('FZ26-BOOK-',booking_id),TIMESTAMP(d,'01:15:00')
      FROM DUAL;
      IF booking_status = 'Cancelled' THEN
        INSERT IGNORE INTO refunds (payment_id,booking_id,amount,reason,status)
        VALUES (payment_id,booking_id,
          CASE selected_pt WHEN 11 THEN 280000 WHEN 12 THEN 320000 ELSE 260000 END,
          'Hoàn tiền buổi tập đã hủy - dữ liệu mẫu','Success');
      ELSE
        INSERT IGNORE INTO pt_earnings (pt_id,booking_id,amount,payment_status,paid_at)
        VALUES (selected_pt,booking_id,
          CASE selected_pt WHEN 11 THEN 280000 WHEN 12 THEN 320000 ELSE 260000 END,
          'Paid',TIMESTAMP(d,'01:30:00'));
      END IF;
      SET booking_id = booking_id + 1;
    END IF;
    SET d = DATE_ADD(d, INTERVAL 1 DAY);
  END WHILE;
END//
DELIMITER ;
CALL seed_fitzone_2026();
DROP PROCEDURE IF EXISTS seed_fitzone_2026;

INSERT INTO notifications (user_id,type,title,content,reference_id)
SELECT 14,'Membership','Gói hội viên đang hoạt động','Gói 3 tháng có hiệu lực từ 01/10 đến hết 29/12/2026.',101
WHERE NOT EXISTS (SELECT 1 FROM notifications WHERE user_id=14 AND title='Gói hội viên đang hoạt động');
INSERT INTO notifications (user_id,type,title,content,reference_id)
SELECT 15,'Membership','Chờ thanh toán','Gói 1 tháng đang chờ thanh toán để được kích hoạt.',102
WHERE NOT EXISTS (SELECT 1 FROM notifications WHERE user_id=15 AND title='Chờ thanh toán');

-- Test accounts (all password: Fitness@123):
-- PT: pt_ha / pt_phuc / pt_thao
-- Member: member_linh (Active membership), member_quan (PendingPayment),
--         member_ngan (Expired membership), member_khoi (No membership)
