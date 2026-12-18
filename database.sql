1.	database.sql
CREATE DATABASE event_booking;
USE event_booking;

CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(100) NOT NULL,
    email VARCHAR(150) UNIQUE NOT NULL,
    mobile VARCHAR(20) NOT NULL,
    password_hash VARCHAR(255) NOT NULL
);

CREATE TABLE events (
    id INT AUTO_INCREMENT PRIMARY KEY,
    event_name VARCHAR(150) NOT NULL,
    category VARCHAR(80) NOT NULL,
    event_date DATE NOT NULL,
    event_time TIME NOT NULL,
    venue VARCHAR(200) NOT NULL,
    ticket_price DECIMAL(10,2) NOT NULL,
    available_seats INT NOT NULL
);

CREATE TABLE bookings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    booking_code VARCHAR(30) UNIQUE NOT NULL,
    user_id INT NOT NULL,
    event_id INT NOT NULL,
    tickets INT NOT NULL,
    total_amount DECIMAL(10,2) NOT NULL,
    status ENUM('Confirmed','Cancelled') DEFAULT 'Confirmed',
    booked_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id),
    FOREIGN KEY (event_id) REFERENCES events(id)
);

INSERT INTO events
(event_name, category, event_date, event_time, venue, ticket_price, available_seats)
VALUES
('Tech Innovation Summit', 'Technology', '2027-02-15',
 '10:00:00', 'City Convention Centre', 499, 120),

('Live Music Night', 'Music', '2027-03-05',
 '18:30:00', 'Open Air Auditorium', 799, 80),

('Photography Workshop', 'Workshop', '2027-03-20',
 '11:00:00', 'Creative Studio Hall', 299, 35);

