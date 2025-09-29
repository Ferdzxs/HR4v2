-- One-off migration to add employee_compensation and view, plus seed rows
USE hr4_compensation_intelli;

CREATE TABLE IF NOT EXISTS employee_compensation (
    id INT AUTO_INCREMENT PRIMARY KEY,
    employee_id INT NOT NULL,
    base_salary DECIMAL(12,2) NOT NULL,
    pay_frequency ENUM('Monthly','SemiMonthly','BiWeekly','Weekly') DEFAULT 'Monthly',
    allowance_total DECIMAL(12,2) DEFAULT 0,
    currency CHAR(3) DEFAULT 'PHP',
    effective_date DATE NOT NULL,
    end_date DATE NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (employee_id) REFERENCES employees(id)
);

CREATE OR REPLACE VIEW v_employee_current_compensation AS
SELECT ec.employee_id,
       ec.base_salary,
       ec.pay_frequency,
       ec.allowance_total,
       ec.currency,
       ec.effective_date
FROM employee_compensation ec
JOIN (
    SELECT employee_id, MAX(effective_date) AS max_eff
    FROM employee_compensation
    WHERE end_date IS NULL OR end_date >= CURDATE()
    GROUP BY employee_id
) t
  ON t.employee_id = ec.employee_id AND t.max_eff = ec.effective_date;

-- Seed if empty
INSERT INTO employee_compensation (employee_id, base_salary, pay_frequency, allowance_total, currency, effective_date, end_date)
SELECT 1, 52000.00, 'Monthly', 5000.00, 'PHP', '2024-01-01', NULL WHERE NOT EXISTS (SELECT 1 FROM employee_compensation WHERE employee_id=1);
INSERT INTO employee_compensation (employee_id, base_salary, pay_frequency, allowance_total, currency, effective_date, end_date)
SELECT 2, 78000.00, 'Monthly', 8000.00, 'PHP', '2024-01-01', NULL WHERE NOT EXISTS (SELECT 1 FROM employee_compensation WHERE employee_id=2);
INSERT INTO employee_compensation (employee_id, base_salary, pay_frequency, allowance_total, currency, effective_date, end_date)
SELECT 3, 38000.00, 'Monthly', 3000.00, 'PHP', '2024-01-01', NULL WHERE NOT EXISTS (SELECT 1 FROM employee_compensation WHERE employee_id=3);
INSERT INTO employee_compensation (employee_id, base_salary, pay_frequency, allowance_total, currency, effective_date, end_date)
SELECT 4, 72000.00, 'Monthly', 7000.00, 'PHP', '2024-01-01', NULL WHERE NOT EXISTS (SELECT 1 FROM employee_compensation WHERE employee_id=4);
INSERT INTO employee_compensation (employee_id, base_salary, pay_frequency, allowance_total, currency, effective_date, end_date)
SELECT 5, 58000.00, 'Monthly', 4000.00, 'PHP', '2024-01-01', NULL WHERE NOT EXISTS (SELECT 1 FROM employee_compensation WHERE employee_id=5);
INSERT INTO employee_compensation (employee_id, base_salary, pay_frequency, allowance_total, currency, effective_date, end_date)
SELECT 6, 75000.00, 'Monthly', 15000.00, 'PHP', '2024-07-01', NULL WHERE NOT EXISTS (SELECT 1 FROM employee_compensation WHERE employee_id=6);
INSERT INTO employee_compensation (employee_id, base_salary, pay_frequency, allowance_total, currency, effective_date, end_date)
SELECT 7, 28000.00, 'Monthly', 2500.00, 'PHP', '2024-04-01', NULL WHERE NOT EXISTS (SELECT 1 FROM employee_compensation WHERE employee_id=7);


