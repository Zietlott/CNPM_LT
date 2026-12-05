<div class="modal admin-form-modal operations-account-modal" id="staffCreateModal" tabindex="-1" aria-labelledby="staffCreateTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <form novalidate id="staffAccountForm" class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="staffCreateTitle">Thêm nhân viên</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body" data-form-errors>
                <div class="operations-account-fields">
                    <div><label for="staffName" class="saas-form-label">Họ và tên <span class="admin-form-required" aria-hidden="true">*</span></label>
                        <input id="staffName" name="full_name" class="saas-form-control" placeholder="Nguyễn Minh Anh" autocomplete="name" required maxlength="100"></div>
                    <div><label for="staffEmail" class="saas-form-label">Email đăng nhập <span class="admin-form-required" aria-hidden="true">*</span></label>
                        <input id="staffEmail" name="email" type="email" class="saas-form-control" placeholder="nhanvien@example.com" autocomplete="email" required maxlength="150"></div>
                    <div><label for="staffPhone" class="saas-form-label">Số điện thoại <span class="admin-form-required" aria-hidden="true">*</span></label>
                        <input id="staffPhone" name="phone" type="tel" class="saas-form-control" placeholder="0901234567" autocomplete="tel" required maxlength="20"></div>
                    <div><label for="staffPassword" class="saas-form-label">Mật khẩu khởi tạo <span class="admin-form-required" aria-hidden="true">*</span></label>
                        <input id="staffPassword" name="password" type="password" class="saas-form-control" placeholder="Tối thiểu 8 ký tự" minlength="8" maxlength="72" autocomplete="new-password" required></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="fz-btn fz-btn--secondary" data-bs-dismiss="modal">Hủy</button>
                <button type="submit" class="fz-btn fz-btn--primary">Tạo tài khoản</button>
            </div>
        </form>
    </div>
</div>
<div class="modal admin-form-modal operations-account-modal" id="accountEditModal" tabindex="-1" aria-labelledby="accountEditTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <form novalidate id="accountSettingsForm" class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="accountEditTitle">Chỉnh sửa tài khoản</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body" data-form-errors>
                <input type="hidden" name="user_id">
                <div class="operations-account-identity">
                    <strong id="editAccountName"></strong>
                    <span id="editAccountEmail"></span>
                </div>
                <div class="operations-account-fields">
                    <div><label for="editAccountRole" class="saas-form-label">Vai trò</label>
                        <select id="editAccountRole" name="role" class="form-select"><option value="Staff">Nhân viên</option><option value="Admin">Quản trị viên</option></select></div>
                    <div><label for="editAccountStatus" class="saas-form-label">Trạng thái</label>
                        <select id="editAccountStatus" name="status" class="form-select">
                            <option value="Active">Đang hoạt động</option>
                            <option value="Locked">Đã khóa</option>
                            <option value="Disabled">Đã vô hiệu hóa</option>
                        </select></div>
                    <div class="operations-composer-wide"><label for="editAccountPassword" class="saas-form-label">Mật khẩu tạm mới</label>
                        <input id="editAccountPassword" name="temporary_password" class="saas-form-control" type="password" minlength="8" maxlength="72" placeholder="Để trống để giữ mật khẩu hiện tại" autocomplete="new-password"></div>
                </div>
                <div class="staff-permission-section" data-staff-permissions hidden>
                    <h3>Quyền nhân viên</h3>
                    <?php foreach ([
                        'Lịch tập' => ['BOOKING_VIEW' => 'Xem lịch', 'BOOKING_CONFIRM' => 'Xác nhận lịch', 'BOOKING_CANCEL' => 'Hủy lịch'],
                        'Hội viên và huấn luyện viên' => [
                            'MEMBER_MANAGE' => 'Quản lý hội viên', 'ACCOUNT_LOCK' => 'Khóa và mở khóa tài khoản',
                            'MEMBERSHIP_VIEW' => 'Xem gói của hội viên', 'MEMBERSHIP_MANAGE' => 'Quản lý gói hội viên', 'PT_MANAGE' => 'Quản lý PT',
                            'PLAN_VIEW' => 'Xem gói tập', 'PLAN_MANAGE' => 'Quản lý gói tập',
                        ],
                        'Thanh toán và thông báo' => [
                            'PAYMENT_VIEW' => 'Xem thanh toán', 'REPORT_VIEW' => 'Xem báo cáo',
                            'NOTIFICATION_MANAGE' => 'Quản lý thông báo',
                        ],
                    ] as $group => $permissions): ?>
                        <fieldset class="operations-permissions">
                            <legend><?= e($group) ?></legend>
                            <div class="operations-permission-grid">
                                <?php foreach ($permissions as $permission => $label): ?>
                                    <label><input class="form-check-input" type="checkbox" name="permissions" value="<?= e($permission) ?>"> <?= e($label) ?></label>
                                <?php endforeach; ?>
                            </div>
                        </fieldset>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="fz-btn fz-btn--secondary" data-bs-dismiss="modal">Hủy</button>
                <button type="submit" class="fz-btn fz-btn--primary">Lưu thay đổi</button>
            </div>
        </form>
    </div>
</div>
