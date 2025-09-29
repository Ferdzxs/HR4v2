USE hr4_compensation_intelli;

-- Add two new employees for missing roles: Compensation Manager and Payroll Administrator
INSERT INTO employees (employee_number, first_name, last_name, department_id, position_id, hire_date, status) VALUES
('EMP008', 'Paolo', 'Santos', 6, 6, '2023-03-15', 'Active'), -- Compensation Manager in HR (using HR Manager position id 6)
('EMP009', 'Grace', 'Lim', 7, 7, '2022-11-01', 'Active');   -- Payroll Administrator in Administration (position id 7)

-- Employee details
INSERT INTO employee_details (employee_id, birth_date, gender, civil_status, contact_number, email, address, emergency_contact_name, emergency_contact_number, sss_no, philhealth_no, pagibig_no, tin_no, employment_type) VALUES
((SELECT id FROM employees WHERE employee_number='EMP008'), '1987-02-10', 'M', 'Married', '09170000008', 'paolo.santos@hospital.com', '123 HR Ave, Quezon City', 'Lara Santos', '09180000008', '03-8000000-8', '12-800000000-8', '8000-0000-0008', '800-000-000-008', 'Regular'),
((SELECT id FROM employees WHERE employee_number='EMP009'), '1990-05-21', 'F', 'Single', '09170000009', 'grace.lim@hospital.com', '456 Admin St, Manila', 'Peter Lim', '09180000009', '03-9000000-9', '12-900000000-9', '9000-0000-0009', '900-000-000-009', 'Regular');

-- Bank accounts
INSERT INTO bank_accounts (employee_id, bank_name, account_number) VALUES
((SELECT id FROM employees WHERE employee_number='EMP008'), 'BPI', '8901234567'),
((SELECT id FROM employees WHERE employee_number='EMP009'), 'BDO', '9012345678');

-- Users for new roles (initial hash; you can run password.php to set Password123!)
-- Hash used below is a known bcrypt of 'password'
INSERT INTO users (username, password_hash, role_id, employee_id) VALUES
('compmgr', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 2, (SELECT id FROM employees WHERE employee_number='EMP008')),
('padmin',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 4, (SELECT id FROM employees WHERE employee_number='EMP009'));

-- Seed compensation for the two new employees
INSERT INTO employee_compensation (employee_id, base_salary, pay_frequency, allowance_total, currency, effective_date, end_date)
SELECT id, 85000.00, 'Monthly', 6000.00, 'PHP', '2024-01-01', NULL FROM employees WHERE employee_number='EMP008';
INSERT INTO employee_compensation (employee_id, base_salary, pay_frequency, allowance_total, currency, effective_date, end_date)
SELECT id, 50000.00, 'Monthly', 3000.00, 'PHP', '2024-01-01', NULL FROM employees WHERE employee_number='EMP009';


