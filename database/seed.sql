-- =====================================================================
-- Fitness Center - seed.sql (dữ liệu mẫu để dev/test)
-- Chạy sau schema.sql. Bao gồm tài khoản, gói và lịch tập mẫu tháng 06–12/2026.
-- Khi nạp lại vào DB đã có dữ liệu, chỉ nạp phần lịch tập và tài khoản mẫu 2026.
-- Mật khẩu của TẤT CẢ tài khoản mẫu: Fitness@123  (bcrypt cost 10)
-- CHỈ DÙNG CHO MÔI TRƯỜNG DEV - đổi/xóa trước khi triển khai thật.
-- =====================================================================
USE fitness_center;
SET time_zone = '+00:00';
SET @pw = '$2b$10$L1gcpID6Ulvgu/YCF6NrcebAjj9k0xVcZC8l1k68NbSnZXdaZwjFW';

DROP PROCEDURE IF EXISTS seed_fitzone_demo;
DELIMITER //
CREATE PROCEDURE seed_fitzone_demo()
BEGIN
  DECLARE lock_acquired INT DEFAULT 0;
  DECLARE source_user INT DEFAULT 11;
  DECLARE demo_email VARCHAR(255);
  DECLARE demo_username VARCHAR(50);
  DECLARE demo_phone VARCHAR(20);
  DECLARE demo_role VARCHAR(10);
  DECLARE target_user BIGINT UNSIGNED;
  DECLARE next_contact INT DEFAULT 1;
  DECLARE work_day DATE DEFAULT '2026-07-01';
  DECLARE fixture_number INT DEFAULT 1001;
  DECLARE pt_fixture_key VARCHAR(8);
  DECLARE member_row BIGINT UNSIGNED;
  DECLARE pt_row BIGINT UNSIGNED;
  DECLARE membership_row BIGINT UNSIGNED;
  DECLARE schedule_row BIGINT UNSIGNED;
  DECLARE booking_row BIGINT UNSIGNED;
  DECLARE payment_row BIGINT UNSIGNED;
  DECLARE booking_state VARCHAR(20);
  DECLARE fixture_fee DECIMAL(12,2);
  DECLARE payment_code VARCHAR(64);
  DECLARE session_start DATETIME;
  DECLARE session_end DATETIME;
  DECLARE booking_created DATETIME;
  DECLARE demo_note VARCHAR(100) DEFAULT 'Buổi tập mẫu theo lịch sử tháng 07-08/2026';
  DECLARE EXIT HANDLER FOR SQLEXCEPTION
  BEGIN
    ROLLBACK;
    IF lock_acquired = 1 THEN DO RELEASE_LOCK('fitness_center.seed_2026'); END IF;
    RESIGNAL;
  END;

  SET lock_acquired = GET_LOCK('fitness_center.seed_2026', 15);
  IF COALESCE(lock_acquired, 0) <> 1 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Another FitZone demo import is running';
  END IF;

  CREATE TEMPORARY TABLE seed2026_people (
    source_id INT PRIMARY KEY,
    email VARCHAR(255) NOT NULL,
    username VARCHAR(50) NOT NULL,
    phone VARCHAR(20) NOT NULL,
    full_name VARCHAR(150) NOT NULL,
    role VARCHAR(10) NOT NULL,
    user_id BIGINT UNSIGNED NULL
  );
  INSERT INTO seed2026_people
    (source_id,email,username,phone,full_name,role) VALUES
    (7,'member1@fitness.local','member1','0900000021','Nguyễn Văn An','Member'),
    (8,'member2@fitness.local','member2','0900000022','Phạm Thị Bình','Member'),
    (11,'pt.ha@fitness.local','pt_ha','0900000111','Nguyễn Minh Hà','PT'),
    (12,'pt.phuc@fitness.local','pt_phuc','0900000112','Trần Gia Phúc','PT'),
    (13,'pt.thao@fitness.local','pt_thao','0900000113','Lê Thu Thảo','PT'),
    (14,'member.linh@fitness.local','member_linh','0900000141','Đặng Ngọc Linh','Member'),
    (15,'member.quan@fitness.local','member_quan','0900000151','Phạm Minh Quân','Member'),
    (16,'member.ngan@fitness.local','member_ngan','0900000161','Võ Bảo Ngân','Member'),
    (17,'member.khoi@fitness.local','member_khoi','0900000171','Nguyễn Anh Khôi','Member'),
    (18,'member.mai@fitness.local','member_mai','0900000181','Trần Thanh Mai','Member');

  CREATE TEMPORARY TABLE seed2026_memberships (
    fixture_id INT PRIMARY KEY,
    source_user INT NOT NULL,
    plan_name VARCHAR(100) NOT NULL,
    price DECIMAL(12,2) NOT NULL,
    days INT NOT NULL,
    start_date DATE NULL,
    end_date DATE NULL,
    status VARCHAR(20) NOT NULL,
    created_at DATETIME NOT NULL,
    payment_code VARCHAR(64) NOT NULL,
    user_id BIGINT UNSIGNED NULL,
    plan_id BIGINT UNSIGNED NULL,
    membership_id BIGINT UNSIGNED NULL
  );
  INSERT INTO seed2026_memberships
    (fixture_id,source_user,plan_name,price,days,start_date,end_date,status,created_at,payment_code) VALUES
    (101,14,'Gói 3 tháng',1350000,90,'2026-10-01','2026-12-29','Active','2026-10-01 03:00:00','FZ26-MEM-001'),
    (102,15,'Gói 1 tháng',500000,30,NULL,NULL,'PendingPayment','2026-12-02 03:00:00','FZ26-MEM-002'),
    (103,16,'Gói 6 tháng',2500000,180,'2026-06-01','2026-11-27','Expired','2026-06-01 03:00:00','FZ26-MEM-003'),
    (104,14,'Gói 3 tháng',1350000,60,'2026-07-01','2026-08-29','Expired','2026-07-01 03:00:00','FZ26-MEM-004'),
    (105,7,'Gói 3 tháng',1350000,90,'2026-06-01','2026-08-29','Active','2026-05-30 02:00:00','FZ26-MEM-005'),
    (106,7,'Gói 1 tháng',500000,30,'2026-08-30','2026-09-28','Active','2026-08-28 02:00:00','FZ26-MEM-006'),
    (107,7,'Gói 1 tháng',500000,30,'2026-09-29','2026-10-28','Active','2026-09-27 02:00:00','FZ26-MEM-007'),
    (108,8,'Gói 6 tháng',2500000,180,'2026-06-01','2026-11-27','Active','2026-05-30 02:00:00','FZ26-MEM-008'),
    (109,14,'Gói 1 tháng',500000,30,'2026-06-01','2026-06-30','Active','2026-05-30 03:00:00','FZ26-MEM-009'),
    (110,14,'Gói 1 tháng',500000,30,'2026-08-30','2026-09-28','Active','2026-08-28 03:00:00','FZ26-MEM-010'),
    (111,18,'Gói 6 tháng',2500000,180,'2026-06-01','2026-11-27','Active','2026-05-30 04:00:00','FZ26-MEM-011'),
    (112,18,'Gói 3 tháng',1350000,90,'2026-11-28','2027-02-25','Active','2026-11-26 04:00:00','FZ26-MEM-012');

  START TRANSACTION;

  -- Khởi tạo dữ liệu nền một lần, dùng ID cố định trên cơ sở dữ liệu trống.
  IF NOT EXISTS (SELECT 1 FROM users) AND NOT EXISTS (SELECT 1 FROM membership_plans) THEN
    -- ---------- Users: 1 Admin, 2 Staff, 3 PT, 4 Member (1 Member bị khóa để test AUTH-02) ----------
    INSERT INTO users (id, email, username, password_hash, full_name, phone, role, status) VALUES
     (1,  'admin@fitness.local',   'admin',    @pw, 'Quản Trị Viên',      '0900000001', 'Admin',  'Active'),
     (2,  'staff1@fitness.local',  'staff1',   @pw, 'Lê Thị Hoa',         '0900000002', 'Staff',  'Active'),
     (3,  'staff2@fitness.local',  'staff2',   @pw, 'Trần Văn Nam',       '0900000003', 'Staff',  'Active'),
     (4,  'pt1@fitness.local',     'pt_minh',  @pw, 'Đỗ Quang Minh',      '0900000011', 'PT',     'Active'),
     (5,  'pt2@fitness.local',     'pt_lan',   @pw, 'Vũ Ngọc Lan',        '0900000012', 'PT',     'Active'),
     (6,  'pt3@fitness.local',     'pt_khoa',  @pw, 'Bùi Anh Khoa',       '0900000013', 'PT',     'Active'),
     (7,  'member1@fitness.local', 'member1',  @pw, 'Nguyễn Văn An',      '0900000021', 'Member', 'Active'),
     (8,  'member2@fitness.local', 'member2',  @pw, 'Phạm Thị Bình',      '0900000022', 'Member', 'Active'),
     (9,  'member3@fitness.local', 'member3',  @pw, 'Hoàng Minh Châu',    '0900000023', 'Member', 'Active'),
     (10, 'locked@fitness.local',  'locked',   @pw, 'Tài Khoản Bị Khóa',  '0900000024', 'Member', 'Locked');

    INSERT INTO member_profiles (user_id, date_of_birth, gender, address, emergency_contact, health_note) VALUES
     (7,  '1998-03-14', 'Male',   'Quận 1, TP.HCM',     'Nguyễn Văn Bố - 0911111111', NULL),
     (8,  '2000-07-02', 'Female', 'Quận 3, TP.HCM',     'Phạm Văn Cha - 0922222222',  'Đau gối nhẹ'),
     (9,  '1995-11-25', 'Female', 'TP. Thủ Đức',        'Hoàng Văn Anh - 0933333333', NULL),
     (10, '1999-01-01', 'Male',   'Quận 7, TP.HCM',     NULL,                         NULL);

    INSERT INTO pt_profiles (user_id, specialty, bio, experience_years, hourly_rate, approval_status, accepting_bookings, gender) VALUES
     (4, 'Tăng cơ, Powerlifting',      'PT 6 năm kinh nghiệm, chuyên tăng cơ và sức mạnh.',  6, 300000.00, 'Approved', 1, 'Male'),
     (5, 'Giảm cân, Yoga, Cardio',     'Chuyên giảm mỡ an toàn và cải thiện thể lực tổng quát.', 4, 250000.00, 'Approved', 1, 'Female'),
     (6, 'Phục hồi chấn thương',       'Cựu vận động viên, chuyên phục hồi chức năng.',      8, 350000.00, 'Approved', 1, 'Male');

    -- Staff 2 có quyền xem báo cáo, quản lý Booking và xem Payment; Staff 3 quản lý Membership/PT
    INSERT INTO staff_permissions (staff_id, permission, granted_by) VALUES
     (2, 'REPORT_VIEW',        1),
     (2, 'BOOKING_MANAGE',     1),
     (2, 'PAYMENT_VIEW',       1),
     (3, 'MEMBERSHIP_MANAGE',  1),
     (3, 'PT_MANAGE',          1);

    -- ---------- Membership Plans ----------
    INSERT INTO membership_plans (id, name, price, duration_days, description, status) VALUES
     (1, 'Gói 1 tháng',  500000.00,   30, 'Sử dụng phòng tập 30 ngày, được đặt lịch PT.',  'Active'),
     (2, 'Gói 3 tháng', 1350000.00,   90, 'Tiết kiệm 10% so với mua lẻ 3 tháng.',            'Active'),
     (3, 'Gói 6 tháng', 2500000.00,  180, 'Tiết kiệm 17%, ưu tiên đặt lịch PT.',             'Active'),
     (4, 'Gói 12 tháng',4500000.00,  365, 'Gói tốt nhất cho hội viên lâu dài.',              'Active'),
     (5, 'Gói thử 7 ngày', 99000.00,   7, 'Gói trải nghiệm - đã ngừng cung cấp.',            'Discontinued');

    -- ---------- Membership mẫu: member1 đang Active (đã thanh toán), member2 chờ thanh toán ----------
    INSERT INTO memberships (id, member_id, plan_id, plan_name_snapshot, price_snapshot, duration_days_snapshot,
                             start_date, end_date, status) VALUES
     (1, 7, 2, 'Gói 3 tháng', 1350000.00, 90, DATE_SUB(CURDATE(), INTERVAL 10 DAY), DATE_ADD(CURDATE(), INTERVAL 79 DAY), 'Active'),
     (2, 8, 1, 'Gói 1 tháng',  500000.00, 30, NULL, NULL, 'PendingPayment');

    INSERT INTO payments (id, member_id, booking_id, membership_id, amount, status, transaction_code, paid_at) VALUES
     (1, 7, NULL, 1, 1350000.00, 'Success', 'DEMO-SEED-0001', DATE_SUB(NOW(), INTERVAL 10 DAY)),
     (2, 8, NULL, 2,  500000.00, 'Pending', NULL, NULL);

    INSERT INTO membership_status_history (membership_id, old_status, new_status, reason, changed_by) VALUES
     (1, 'PendingPayment', 'Active', 'Thanh toán thành công', NULL);

    -- ---------- Schedules: mỗi PT có các khung giờ 1 tiếng, từ ngày +2 đến +8 ----------
    -- Khung giờ VN: 07:00, 08:00, 17:00, 18:00 = UTC 00:00, 01:00, 10:00, 11:00 (DB lưu UTC)
    -- Bắt đầu từ +2 ngày để thỏa quy tắc "đặt trước tối thiểu 24 giờ".
    INSERT INTO schedules (pt_id, start_at, end_at, status)
    WITH RECURSIVE d (n) AS (
      SELECT 2 UNION ALL SELECT n + 1 FROM d WHERE n < 8
    ),
    h (hr) AS (
      SELECT 0 UNION ALL SELECT 1 UNION ALL SELECT 10 UNION ALL SELECT 11
    )
    SELECT p.id,
           TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL d.n DAY), MAKETIME(h.hr, 0, 0)),
           TIMESTAMP(DATE_ADD(CURDATE(), INTERVAL d.n DAY), MAKETIME(h.hr + 1, 0, 0)),
           'Open'
    FROM (SELECT 4 AS id UNION ALL SELECT 5 UNION ALL SELECT 6) p
    CROSS JOIN d CROSS JOIN h;

    -- ---------- Thông báo mẫu ----------
    INSERT INTO notifications (user_id, type, title, content, reference_id) VALUES
     (7, 'Membership', 'Đăng ký gói thành công', 'Gói 3 tháng của bạn đã được kích hoạt.', 1),
     (8, 'Membership', 'Chờ thanh toán',         'Vui lòng thanh toán Gói 1 tháng để kích hoạt.', 2);

    INSERT INTO audit_logs (actor_id, action, entity_type, entity_id, new_value) VALUES
     (1, 'STAFF_PERMISSION_GRANT', 'user', 2, JSON_OBJECT('permission', 'REPORT_VIEW'));
  END IF;

  -- An existing email is the same demo account only if its role matches.
  IF EXISTS (
    SELECT 1 FROM seed2026_people f JOIN users u ON u.email = f.email WHERE u.role <> f.role
  ) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'A demo email is already assigned to another role';
  END IF;

  UPDATE seed2026_people f JOIN users u ON u.email = f.email
  SET f.user_id = u.id WHERE f.source_id IN (7,8) AND u.role = 'Member';

  WHILE source_user <= 18 DO
    SELECT email, username, phone, role
    INTO demo_email, demo_username, demo_phone, demo_role
    FROM seed2026_people WHERE source_id = source_user;
    SELECT MIN(id) INTO target_user FROM users WHERE email = demo_email;
    IF target_user IS NULL THEN
      WHILE EXISTS (SELECT 1 FROM users WHERE username = demo_username) DO
        SET demo_username = CONCAT('fitzone_2026_', source_user, '_', next_contact);
        SET next_contact = next_contact + 1;
      END WHILE;
      WHILE EXISTS (SELECT 1 FROM users WHERE phone = demo_phone) DO
        SET demo_phone = CAST(900260000 + next_contact AS CHAR);
        SET demo_phone = CONCAT('0', demo_phone);
        SET next_contact = next_contact + 1;
      END WHILE;
      INSERT INTO users (email,username,password_hash,full_name,phone,role,status)
      SELECT demo_email,demo_username,@pw,full_name,demo_phone,demo_role,'Active'
      FROM seed2026_people WHERE source_id = source_user;
      SET target_user = LAST_INSERT_ID();
    END IF;
    UPDATE seed2026_people SET user_id = target_user WHERE source_id = source_user;
    SET source_user = source_user + 1;
  END WHILE;

  INSERT INTO pt_profiles (user_id,specialty,bio,experience_years,hourly_rate,approval_status,accepting_bookings,date_of_birth,gender)
  SELECT f.user_id, d.specialty, d.bio, d.years, d.rate, 'Approved', 1, d.birth, d.gender
  FROM seed2026_people f JOIN (
    SELECT 11 AS source_id,'Giảm mỡ, HIIT, thể lực nền' AS specialty,
           'Tập trung xây dựng thói quen vận động, giảm mỡ và cải thiện sức bền theo lộ trình cá nhân.' AS bio,
           5 AS years,280000 AS rate,'1994-04-18' AS birth,'Female' AS gender
    UNION ALL SELECT 12,'Tăng cơ, Strength Training',
           'Huấn luyện sức mạnh, kỹ thuật compound và chương trình tăng cơ phù hợp từng cấp độ.',7,320000,'1991-09-07','Male'
    UNION ALL SELECT 13,'Yoga, Mobility, phục hồi vận động',
           'Hướng dẫn yoga, cải thiện độ linh hoạt và vận động an toàn cho người mới.',4,260000,'1996-12-11','Female'
  ) d ON d.source_id = f.source_id
  WHERE NOT EXISTS (SELECT 1 FROM pt_profiles p WHERE p.user_id = f.user_id);

  INSERT INTO member_profiles (user_id,date_of_birth,gender,address,emergency_contact)
  SELECT f.user_id,d.birth,d.gender,d.address,d.emergency_contact
  FROM seed2026_people f JOIN (
    SELECT 14 AS source_id,'2001-02-12' AS birth,'Female' AS gender,'Quận 3, TP.HCM' AS address,'Đặng Văn Sơn - 0901111114' AS emergency_contact
    UNION ALL SELECT 15,'1997-06-20','Male','Quận Bình Thạnh, TP.HCM','Phạm Thu Hà - 0901111115'
    UNION ALL SELECT 16,'1999-10-05','Female','Quận Gò Vấp, TP.HCM','Võ Bảo Ngân - 0901111116'
    UNION ALL SELECT 17,'2002-01-29','Male','Thành phố Thủ Đức, TP.HCM','Nguyễn Thị Mai - 0901111117'
    UNION ALL SELECT 18,'2000-03-16','Female','Quận 7, TP.HCM','Trần Văn Hải - 0901111118'
  ) d ON d.source_id = f.source_id
  WHERE NOT EXISTS (SELECT 1 FROM member_profiles p WHERE p.user_id = f.user_id);

  UPDATE seed2026_memberships f
  JOIN seed2026_people u ON u.source_id = f.source_user
  JOIN membership_plans p ON p.name = f.plan_name
  SET f.user_id = u.user_id, f.plan_id = p.id;
  IF EXISTS (SELECT 1 FROM seed2026_memberships WHERE plan_id IS NULL) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Load the base membership plans before the 2026 demo';
  END IF;
  UPDATE seed2026_memberships SET status = 'Expired'
  WHERE status = 'Active' AND end_date < DATE(UTC_TIMESTAMP() + INTERVAL 7 HOUR);

  INSERT INTO memberships
    (member_id,plan_id,plan_name_snapshot,price_snapshot,duration_days_snapshot,start_date,end_date,status,created_at)
  SELECT f.user_id,f.plan_id,f.plan_name,f.price,f.days,f.start_date,f.end_date,f.status,f.created_at
  FROM seed2026_memberships f
  WHERE f.user_id IS NOT NULL AND NOT EXISTS (
    SELECT 1 FROM memberships m WHERE m.member_id = f.user_id AND m.plan_id = f.plan_id AND m.created_at = f.created_at
  ) AND (f.fixture_id < 105 OR NOT EXISTS (
    SELECT 1 FROM memberships m WHERE m.member_id = f.user_id AND m.status IN ('Active','Expired')
      AND m.start_date <= f.end_date AND m.end_date >= f.start_date
  )) AND (f.status = 'Expired' OR NOT EXISTS (
    SELECT 1 FROM memberships m WHERE m.member_id = f.user_id AND m.status IN ('Active','PendingPayment')
  ));
  UPDATE seed2026_memberships f
  SET f.membership_id = (
    SELECT MIN(m.id) FROM memberships m
    WHERE m.member_id = f.user_id AND m.plan_id = f.plan_id AND m.created_at = f.created_at
  );

  INSERT INTO payments (member_id,membership_id,amount,status,transaction_code,paid_at,created_at)
  SELECT f.user_id,m.id,m.price_snapshot,
         IF(f.status='PendingPayment','Pending','Success'),
         CASE WHEN f.status='PendingPayment' THEN NULL
              WHEN EXISTS (SELECT 1 FROM payments p WHERE p.transaction_code=f.payment_code)
                   THEN CONCAT(f.payment_code,'-M',m.id)
              ELSE f.payment_code END,
         IF(f.status='PendingPayment',NULL,f.created_at),f.created_at
  FROM seed2026_memberships f JOIN memberships m ON m.id=f.membership_id
  WHERE ((f.status='PendingPayment' AND m.status='PendingPayment')
     OR (f.status<>'PendingPayment' AND m.status IN ('Active','Expired')))
    AND NOT EXISTS (
      SELECT 1 FROM payments p WHERE p.membership_id=m.id
        AND p.status=IF(f.status='PendingPayment','Pending','Success')
    );

  INSERT INTO membership_status_history (membership_id,old_status,new_status,reason,changed_by,changed_at)
  SELECT m.id, h.old_status, h.new_status, h.reason, IF(h.new_status='PendingPayment',m.member_id,NULL),
         CASE WHEN h.new_status='Expired' THEN TIMESTAMP(DATE_ADD(m.end_date,INTERVAL 1 DAY)) - INTERVAL 7 HOUR
              ELSE f.created_at END
  FROM seed2026_memberships f JOIN memberships m ON m.id=f.membership_id
  JOIN (
    SELECT NULL AS old_status,'PendingPayment' AS new_status,'Đăng ký gói tập - dữ liệu mẫu 2026' AS reason
    UNION ALL SELECT 'PendingPayment','Active','Thanh toán thành công - dữ liệu mẫu 2026'
    UNION ALL SELECT 'Active','Expired','Gói hội viên hết hạn - dữ liệu mẫu 2026'
  ) h ON (h.new_status=m.status OR (h.new_status='Active' AND m.status='Expired'))
  WHERE ((f.status='PendingPayment' AND m.status='PendingPayment')
     OR (f.status<>'PendingPayment' AND m.status IN ('Active','Expired')))
    AND NOT EXISTS (
      SELECT 1 FROM membership_status_history s
      WHERE s.membership_id=m.id AND s.old_status <=> h.old_status AND s.new_status=h.new_status
    );

  -- Keep existing open or closed schedules, including schedules with different lengths.
  INSERT INTO schedules (pt_id,start_at,end_at,status)
  WITH RECURSIVE dates AS (
    SELECT CAST('2026-06-01' AS DATE) AS day
    UNION ALL SELECT day + INTERVAL 1 DAY FROM dates WHERE day < '2026-12-31'
  ), hours AS (
    SELECT 0 AS start_hour UNION ALL SELECT 2 UNION ALL SELECT 10
  )
  SELECT u.id,TIMESTAMP(d.day,MAKETIME(h.start_hour,0,0)),TIMESTAMP(d.day,MAKETIME(h.start_hour+1,0,0)),'Open'
  FROM users u JOIN pt_profiles p ON p.user_id=u.id
  CROSS JOIN dates d CROSS JOIN hours h
  WHERE (u.email IN ('pt1@fitness.local','pt2@fitness.local','pt3@fitness.local')
      OR u.id IN (SELECT user_id FROM seed2026_people WHERE role='PT'))
    AND u.role='PT' AND u.status='Active' AND p.approval_status='Approved' AND p.accepting_bookings=1
    AND (DAYOFWEEK(d.day) IN (2,4,6) OR d.day = '2026-12-31')
    AND NOT EXISTS (
      SELECT 1 FROM schedules s WHERE s.pt_id=u.id
        AND s.start_at < TIMESTAMP(d.day,MAKETIME(h.start_hour+1,0,0))
        AND s.end_at > TIMESTAMP(d.day,MAKETIME(h.start_hour,0,0))
    );

  -- Seed historical Member sessions in Jul–Aug, retaining the original fixture sequence.
  WHILE work_day <= '2026-08-31' DO
    SET pt_fixture_key=CASE
      WHEN work_day IN ('2026-07-08','2026-08-05','2026-08-19') THEN 'MINH'
      WHEN work_day IN ('2026-07-06','2026-08-17') THEN 'PT2'
      WHEN work_day IN ('2026-07-20','2026-08-21') THEN 'PT3'
      ELSE NULL
    END;
    IF pt_fixture_key IS NOT NULL OR (DAYOFWEEK(work_day) IN (2,4,6) AND MOD(DAYOFYEAR(work_day),2)=0) THEN
      IF pt_fixture_key IS NOT NULL THEN
        SET pt_row=(SELECT u.id FROM users u JOIN pt_profiles p ON p.user_id=u.id
                    WHERE u.email=CASE pt_fixture_key
                      WHEN 'MINH' THEN 'pt1@fitness.local'
                      WHEN 'PT2' THEN 'pt2@fitness.local'
                      WHEN 'PT3' THEN 'pt3@fitness.local'
                    END AND u.role='PT');
        SET membership_row=104;
        SET booking_state='Completed';
        SET fixture_fee=(SELECT hourly_rate FROM pt_profiles WHERE user_id=pt_row);
      ELSE
        SELECT user_id INTO pt_row FROM seed2026_people WHERE source_id=11+MOD(DAYOFYEAR(work_day),3);
        SET membership_row=IF(MOD(DAYOFYEAR(work_day),6)=0,104,103);
        SET booking_state=IF(MOD(DAYOFYEAR(work_day),4)=0,'Cancelled','Completed');
        SET fixture_fee=ELT(1+MOD(DAYOFYEAR(work_day),3),280000,320000,260000);
      END IF;
      SELECT user_id,membership_id INTO member_row,membership_row
      FROM seed2026_memberships WHERE fixture_id=membership_row;
      SET session_start=TIMESTAMP(work_day,'00:00:00');
      SET session_end=TIMESTAMP(work_day,'01:00:00');
      SET booking_created=TIMESTAMP(work_day - INTERVAL 2 DAY,'10:00:00');
      SELECT MIN(id) INTO schedule_row FROM schedules
      WHERE pt_id=pt_row AND start_at<=session_start AND end_at>=session_end AND status='Open';
      SELECT MIN(id) INTO booking_row FROM bookings
      WHERE member_id=member_row AND pt_id=pt_row AND membership_id=membership_row
        AND start_at=session_start AND end_at=session_end AND note=demo_note AND status=booking_state;

      IF booking_row IS NULL AND schedule_row IS NOT NULL AND EXISTS (
        SELECT 1 FROM memberships m WHERE m.id=membership_row AND m.member_id=member_row
          AND work_day BETWEEN m.start_date AND m.end_date
      ) AND NOT EXISTS (
        SELECT 1 FROM bookings b WHERE (b.member_id=member_row OR b.pt_id=pt_row)
          AND b.status IN ('AwaitingPayment','Pending','Confirmed','Completed')
          AND b.start_at<session_end AND b.end_at>session_start
      ) THEN
        INSERT INTO bookings
          (member_id,pt_id,schedule_id,membership_id,start_at,end_at,duration_minutes,fee_snapshot,note,status,cancelled_by,cancel_reason,created_at)
        VALUES (member_row,pt_row,schedule_row,membership_row,session_start,session_end,60,fixture_fee,demo_note,booking_state,
          IF(booking_state='Cancelled',member_row,NULL),IF(booking_state='Cancelled','Hội viên bận, hủy buổi tập mẫu',NULL),booking_created);
        SET booking_row=LAST_INSERT_ID();
      END IF;

      IF booking_row IS NOT NULL THEN
        SELECT fee_snapshot INTO fixture_fee FROM bookings WHERE id=booking_row;
        IF NOT EXISTS (SELECT 1 FROM payments WHERE booking_id=booking_row AND status='Success') THEN
          SET payment_code=IF(pt_fixture_key IS NULL,CONCAT('FZ26-BOOK-',fixture_number),
                              CONCAT('FZ26-',pt_fixture_key,'-',DATE_FORMAT(work_day,'%Y%m%d')));
          IF EXISTS (SELECT 1 FROM payments p WHERE p.transaction_code=payment_code) THEN
            SET payment_code=CONCAT(payment_code,'-B',booking_row);
          END IF;
          INSERT INTO payments (member_id,booking_id,amount,status,transaction_code,paid_at,created_at)
          VALUES (member_row,booking_row,fixture_fee,'Success',payment_code,
                  booking_created + INTERVAL 15 MINUTE,booking_created);
        END IF;
        SELECT MIN(id) INTO payment_row FROM payments
        WHERE booking_id=booking_row AND member_id=member_row AND amount=fixture_fee AND status='Success';
        IF booking_state='Cancelled' AND payment_row IS NOT NULL AND fixture_fee>0
           AND NOT EXISTS (SELECT 1 FROM refunds WHERE booking_id=booking_row)
           AND NOT EXISTS (SELECT 1 FROM pt_earnings WHERE booking_id=booking_row) THEN
          INSERT INTO refunds (payment_id,booking_id,amount,reason,status,created_at)
          VALUES (payment_row,booking_row,fixture_fee,'Hoàn tiền buổi tập đã hủy - dữ liệu mẫu','Success',
                  booking_created + INTERVAL 1 DAY);
        ELSEIF booking_state='Completed' AND payment_row IS NOT NULL
           AND NOT EXISTS (SELECT 1 FROM refunds WHERE booking_id=booking_row)
           AND NOT EXISTS (SELECT 1 FROM pt_earnings WHERE booking_id=booking_row) THEN
          INSERT INTO pt_earnings (pt_id,booking_id,amount,payment_status,paid_at,recorded_at)
          VALUES (pt_row,booking_row,fixture_fee,'Paid',session_end+INTERVAL 30 MINUTE,session_end+INTERVAL 15 MINUTE);
        END IF;
      END IF;
      SET fixture_number=fixture_number + IF(pt_fixture_key IS NULL,1,0);
    END IF;
    SET work_day=work_day+INTERVAL 1 DAY;
  END WHILE;

  -- Fill the seven-month calendar with additional demo bookings, without replacing older fixtures.
  BEGIN
    DECLARE done BOOLEAN DEFAULT FALSE;
    DECLARE seed_now DATETIME DEFAULT UTC_TIMESTAMP();
    DECLARE trainer_key INT;
    DECLARE member_source INT;
    DECLARE slot_cursor CURSOR FOR
      WITH RECURSIVE dates AS (
        SELECT CAST('2026-06-01' AS DATE) AS day
        UNION ALL SELECT day + INTERVAL 1 DAY FROM dates WHERE day < '2026-12-31'
      ), trainers AS (
        SELECT 1 AS fixture_key, 'pt1@fitness.local' AS email
        UNION ALL SELECT 2,'pt2@fitness.local'
        UNION ALL SELECT 3,'pt3@fitness.local'
        UNION ALL SELECT 4,'pt.ha@fitness.local'
        UNION ALL SELECT 5,'pt.phuc@fitness.local'
        UNION ALL SELECT 6,'pt.thao@fitness.local'
      ), slots AS (
        SELECT d.day,t.fixture_key,t.email,0 AS member_source,
          TIMESTAMP(d.day,MAKETIME(ELT(1+MOD(DAYOFYEAR(d.day)+t.fixture_key,3),0,2,10),0,0)) AS starts_at
        FROM dates d CROSS JOIN trainers t
        WHERE d.day IN ('2026-06-01','2026-12-31')
           OR (DAYOFWEEK(d.day) IN (2,4,6) AND MOD(DAYOFYEAR(d.day)+t.fixture_key,5)<2)
        UNION ALL
        SELECT d.day,t.fixture_key,t.email,
          CASE DAYOFWEEK(d.day) WHEN 2 THEN 7 WHEN 4 THEN 8 ELSE 14 END,
          TIMESTAMP(d.day,MAKETIME(ELT(1+MOD(DAYOFYEAR(d.day)+t.fixture_key+1,3),0,2,10),0,0))
        FROM dates d JOIN trainers t ON t.fixture_key=1+MOD(FLOOR(DAYOFYEAR(d.day)/7)+DAYOFWEEK(d.day),6)
        WHERE DAYOFWEEK(d.day) IN (2,4,6)
      )
      SELECT sl.day,sl.fixture_key,sl.member_source,u.id,MIN(s.id),sl.starts_at,p.hourly_rate
      FROM slots sl
      JOIN users u ON u.email=sl.email AND u.role='PT' AND u.status='Active'
      JOIN pt_profiles p ON p.user_id=u.id AND p.approval_status='Approved' AND p.accepting_bookings=1
      JOIN schedules s ON s.pt_id=u.id AND s.status='Open'
        AND s.start_at<=sl.starts_at AND s.end_at>=sl.starts_at + INTERVAL 1 HOUR
      GROUP BY sl.day,sl.fixture_key,sl.member_source,u.id,sl.starts_at,p.hourly_rate
      ORDER BY sl.day,sl.member_source=0,sl.fixture_key;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET done = TRUE;

    OPEN slot_cursor;
    seed_slots: LOOP
      FETCH slot_cursor INTO work_day,trainer_key,member_source,pt_row,schedule_row,session_start,fixture_fee;
      IF done THEN LEAVE seed_slots; END IF;

      SET session_end=session_start + INTERVAL 1 HOUR;
      SET payment_code=IF(member_source=0,
        CONCAT('FZ26-RANGE-',trainer_key,'-',DATE_FORMAT(work_day,'%Y%m%d')),
        CONCAT('FZ26-MEMBER-',member_source,'-',DATE_FORMAT(work_day,'%Y%m%d')));

      IF EXISTS (SELECT 1 FROM payments p WHERE p.transaction_code=payment_code)
         OR (session_end > seed_now AND session_start < seed_now + INTERVAL 24 HOUR)
         OR EXISTS (
           SELECT 1 FROM trainer_leaves l WHERE l.pt_id=pt_row AND l.leave_date=work_day
             AND (l.start_time IS NULL OR l.end_time IS NULL OR (
               l.start_time < TIME(session_end + INTERVAL 7 HOUR)
               AND l.end_time > TIME(session_start + INTERVAL 7 HOUR)
             ))
         ) OR EXISTS (
           SELECT 1 FROM bookings b WHERE b.pt_id=pt_row
             AND b.status IN ('AwaitingPayment','Pending','Confirmed','Completed')
             AND b.start_at<session_end AND b.end_at>session_start
         ) OR EXISTS (
           SELECT 1 FROM booking_change_requests r JOIN bookings b ON b.id=r.booking_id
           WHERE b.pt_id=pt_row AND r.status='Pending'
             AND r.new_start_at<session_end AND r.new_end_at>session_start
         ) THEN
        ITERATE seed_slots;
      END IF;

      SET membership_row=(
        SELECT m.id
        FROM seed2026_people f JOIN users u ON u.id=f.user_id
        JOIN memberships m ON m.member_id=u.id
        WHERE f.source_id IN (7,8,14,16,18) AND u.status='Active'
          AND (member_source=0 OR f.source_id=member_source)
          AND work_day BETWEEN m.start_date AND m.end_date
          AND (m.status='Active' OR (m.status='Expired' AND session_end <= seed_now))
          AND (
            session_end <= seed_now
            OR DATE(seed_now + INTERVAL 7 HOUR) BETWEEN m.start_date AND m.end_date
          )
          AND NOT EXISTS (
            SELECT 1 FROM bookings b WHERE b.member_id=u.id
              AND b.start_at<session_end AND b.end_at>session_start
              AND (b.pt_id=pt_row OR b.status IN ('AwaitingPayment','Pending','Confirmed','Completed'))
          )
          AND NOT EXISTS (
            SELECT 1 FROM booking_change_requests r JOIN bookings b ON b.id=r.booking_id
            WHERE b.member_id=u.id AND r.status='Pending'
              AND r.new_start_at<session_end AND r.new_end_at>session_start
          )
        ORDER BY MOD(
          FIELD(f.source_id,7,8,14,16,18) + trainer_key + FLOOR(DAYOFYEAR(work_day)/7),5
        ), m.start_date DESC, m.id
        LIMIT 1
      );
      IF membership_row IS NULL THEN ITERATE seed_slots; END IF;

      SET member_row=(SELECT m.member_id FROM memberships m WHERE m.id=membership_row);
      SET booking_created=LEAST(session_start - INTERVAL 2 DAY, seed_now - INTERVAL 15 MINUTE);
      SET booking_state=CASE
        WHEN session_end<=seed_now THEN IF(MOD(DAYOFYEAR(work_day)+trainer_key,7)=0,'Cancelled','Completed')
        WHEN session_start>seed_now AND MOD(DAYOFYEAR(work_day)+trainer_key,4)=0 AND (
          SELECT COUNT(*) FROM bookings b
          WHERE b.member_id=member_row AND b.start_at>seed_now
            AND (b.status='Pending' OR (b.status='AwaitingPayment' AND b.hold_expires_at>seed_now))
        )<3 THEN 'Pending'
        ELSE 'Confirmed'
      END;

      INSERT INTO bookings
        (member_id,pt_id,schedule_id,membership_id,start_at,end_at,duration_minutes,fee_snapshot,status,cancelled_by,cancel_reason,created_at)
      VALUES (member_row,pt_row,schedule_row,membership_row,session_start,session_end,60,fixture_fee,booking_state,
        IF(booking_state='Cancelled',member_row,NULL),IF(booking_state='Cancelled','Hội viên bận việc cá nhân',NULL),booking_created);
      SET booking_row=LAST_INSERT_ID();

      INSERT INTO payments (member_id,booking_id,amount,status,transaction_code,paid_at,created_at)
      VALUES (member_row,booking_row,fixture_fee,'Success',payment_code,booking_created + INTERVAL 15 MINUTE,booking_created);
      SET payment_row=LAST_INSERT_ID();

      IF booking_state='Cancelled' AND fixture_fee>0 THEN
        INSERT INTO refunds (payment_id,booking_id,amount,reason,status,created_at)
        VALUES (payment_row,booking_row,fixture_fee,'Hội viên hủy lịch tập','Success',booking_created + INTERVAL 1 DAY);
      ELSEIF booking_state='Completed' THEN
        INSERT INTO pt_earnings (pt_id,booking_id,amount,payment_status,paid_at,recorded_at)
        VALUES (pt_row,booking_row,fixture_fee,
          IF(MOD(DAYOFYEAR(work_day)+trainer_key,4)=0,'Pending','Paid'),
          IF(MOD(DAYOFYEAR(work_day)+trainer_key,4)=0,NULL,LEAST(session_end + INTERVAL 1 HOUR,seed_now)),
          LEAST(session_end + INTERVAL 15 MINUTE,seed_now));
      END IF;
    END LOOP;
    CLOSE slot_cursor;
  END;

  INSERT INTO notifications (user_id,type,title,content,reference_id)
  SELECT m.member_id,'Membership',
    IF(m.status='Active','Gói hội viên đang hoạt động','Chờ thanh toán'),
    IF(m.status='Active','Gói 3 tháng có hiệu lực từ 01/10 đến hết 29/12/2026.','Gói 1 tháng đang chờ thanh toán để được kích hoạt.'),
    m.id
  FROM seed2026_memberships f JOIN memberships m ON m.id=f.membership_id
  WHERE ((f.fixture_id=101 AND m.status='Active') OR (f.fixture_id=102 AND m.status='PendingPayment'))
    AND NOT EXISTS (
      SELECT 1 FROM notifications n WHERE n.user_id=m.member_id AND n.type='Membership' AND n.reference_id=m.id
    );

  -- Show representative events from the demo transactions in the admin inbox.
  INSERT INTO notifications (user_id,type,title,content,reference_id,created_at)
  SELECT admin.id, event.type, event.title, event.content, event.reference_id, event.created_at
  FROM users admin CROSS JOIN (
    SELECT 'Membership' AS type, CONCAT('Đã kích hoạt ', m.plan_name_snapshot) AS title,
           CONCAT(u.full_name, ' đã thanh toán gói hội viên.') AS content,
           m.id AS reference_id, latest.paid_at AS created_at
    FROM (
      SELECT membership_id, paid_at FROM payments
      WHERE status='Success' AND paid_at IS NOT NULL AND transaction_code LIKE 'FZ26-MEM-%'
      ORDER BY paid_at DESC, id DESC LIMIT 2
    ) latest JOIN memberships m ON m.id=latest.membership_id JOIN users u ON u.id=m.member_id
    UNION ALL
    SELECT 'Payment', CONCAT('Đã thanh toán lịch tập #', b.id),
           CONCAT(u.full_name, ' đã thanh toán cho lịch tập PT.'), b.id, latest.paid_at
    FROM (
      SELECT p.booking_id,p.paid_at FROM payments p JOIN bookings b ON b.id=p.booking_id
      WHERE p.status='Success' AND p.paid_at IS NOT NULL
        AND p.transaction_code LIKE 'FZ26-RANGE-%' AND b.status IN ('Pending','Confirmed','Completed')
      ORDER BY p.paid_at DESC, p.id DESC LIMIT 2
    ) latest JOIN bookings b ON b.id=latest.booking_id JOIN users u ON u.id=b.member_id
    UNION ALL
    SELECT 'Refund', CONCAT('Đã hoàn tiền lịch tập #', latest.booking_id),
           'Giao dịch hoàn tiền cho hội viên đã hoàn tất.', latest.booking_id, latest.created_at
    FROM (
      SELECT r.booking_id,r.created_at FROM refunds r JOIN payments p ON p.id=r.payment_id
      WHERE r.status='Success' AND p.transaction_code LIKE 'FZ26-RANGE-%'
      ORDER BY r.created_at DESC,r.id DESC LIMIT 1
    ) latest
  ) event
  WHERE admin.role='Admin' AND admin.status='Active'
    AND NOT EXISTS (
      SELECT 1 FROM notifications n WHERE n.user_id=admin.id AND n.type=event.type
        AND n.reference_id=event.reference_id AND n.title=event.title
    );

  COMMIT;
  DROP TEMPORARY TABLE seed2026_memberships, seed2026_people;
  DO RELEASE_LOCK('fitness_center.seed_2026');
END//
DELIMITER ;
CALL seed_fitzone_demo();
DROP PROCEDURE IF EXISTS seed_fitzone_demo;
