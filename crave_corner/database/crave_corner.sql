
CREATE DATABASE IF NOT EXISTS crave_corner;
USE crave_corner;

CREATE TABLE menu_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    description TEXT,
    category VARCHAR(50) NOT NULL,
    price DECIMAL(10,2) NOT NULL,
    image VARCHAR(500),
    availability ENUM('Available','Unavailable') DEFAULT 'Available'
);

CREATE TABLE orders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    customer_name VARCHAR(100) NOT NULL,
    phone VARCHAR(30) NOT NULL,
    address TEXT NOT NULL,
    total DECIMAL(10,2) NOT NULL,
    status ENUM('Pending','Preparing','Completed','Cancelled') DEFAULT 'Pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE order_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL,
    menu_id INT NOT NULL,
    item_name VARCHAR(100) NOT NULL,
    quantity INT NOT NULL,
    price DECIMAL(10,2) NOT NULL,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
);

INSERT INTO menu_items (name, description, category, price, image, availability) VALUES
('Chicken Adobo', 'Filipino chicken cooked in soy sauce and vinegar.', 'Meals', 120, 'https://images.unsplash.com/photo-1604908176997-125f25cc6f3d?w=600', 'Available'),
('Pork Sisig', 'Sizzling pork sisig with onions and seasoning.', 'Meals', 150, 'https://images.unsplash.com/photo-1547592180-85f173990554?w=600', 'Available'),
('Grilled Chicken', 'Grilled chicken served with rice.', 'Meals', 180, 'https://images.unsplash.com/photo-1532550907401-a500c9a57435?w=600', 'Unavailable'),
('French Fries', 'Crispy golden potato fries.', 'Snacks', 65, 'https://images.unsplash.com/photo-1573080496219-bb080dd4f877?w=600', 'Available'),
('Burger', 'Juicy burger with fresh vegetables.', 'Snacks', 95, 'https://images.unsplash.com/photo-1568901346375-23c9450c58cd?w=600', 'Available'),
('Iced Coffee', 'Cold and refreshing iced coffee.', 'Drinks', 75, 'https://images.unsplash.com/photo-1461023058943-07fcbe16d735?w=600', 'Available'),
('Fruit Shake', 'Fresh and delicious fruit shake.', 'Drinks', 85, 'https://images.unsplash.com/photo-1505252585461-04db1eb84625?w=600', 'Unavailable');
