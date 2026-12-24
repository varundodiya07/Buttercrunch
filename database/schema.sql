CREATE DATABASE IF NOT EXISTS `buttercrunch_db` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `buttercrunch_db`;

-- Admins Table
CREATE TABLE IF NOT EXISTS `admins` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL,
    `email` VARCHAR(100) NOT NULL UNIQUE,
    `password` VARCHAR(255) NOT NULL,
    `avatar` VARCHAR(255) DEFAULT 'default-avatar.jpg',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Users Table
CREATE TABLE IF NOT EXISTS `users` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL,
    `email` VARCHAR(100) NOT NULL UNIQUE,
    `password` VARCHAR(255) NOT NULL,
    `phone` VARCHAR(20) DEFAULT NULL,
    `address` TEXT DEFAULT NULL,
    `avatar` VARCHAR(255) DEFAULT 'default-avatar.png',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Categories Table
CREATE TABLE IF NOT EXISTS `categories` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL,
    `slug` VARCHAR(100) NOT NULL UNIQUE,
    `image` VARCHAR(255) DEFAULT 'default-category.jpg',
    `description` TEXT DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Products Table
CREATE TABLE IF NOT EXISTS `products` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `category_id` INT NOT NULL,
    `name` VARCHAR(255) NOT NULL,
    `slug` VARCHAR(255) NOT NULL UNIQUE,
    `description` TEXT NOT NULL,
    `ingredients` TEXT DEFAULT NULL,
    `nutrition_facts` TEXT DEFAULT NULL,
    `weight` VARCHAR(50) NOT NULL,
    `price` DECIMAL(10,2) NOT NULL,
    `discount_price` DECIMAL(10,2) DEFAULT NULL,
    `stock` INT NOT NULL DEFAULT 0,
    `featured` TINYINT(1) DEFAULT 0,
    `best_seller` TINYINT(1) DEFAULT 0,
    `image` VARCHAR(255) NOT NULL,
    `gallery` TEXT DEFAULT NULL,
    `video` VARCHAR(255) DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`category_id`) REFERENCES `categories`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Coupons Table
CREATE TABLE IF NOT EXISTS `coupons` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `code` VARCHAR(50) NOT NULL UNIQUE,
    `discount_percentage` DECIMAL(5,2) NOT NULL,
    `min_order_amount` DECIMAL(10,2) DEFAULT 0.00,
    `expiry_date` DATE NOT NULL,
    `status` ENUM('active', 'inactive') DEFAULT 'active'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Orders Table
CREATE TABLE IF NOT EXISTS `orders` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `order_number` VARCHAR(50) NOT NULL UNIQUE,
    `user_id` INT NOT NULL,
    `subtotal` DECIMAL(10,2) NOT NULL,
    `discount` DECIMAL(10,2) DEFAULT 0.00,
    `total_amount` DECIMAL(10,2) NOT NULL,
    `shipping_address` TEXT NOT NULL,
    `payment_method` VARCHAR(50) NOT NULL DEFAULT 'COD',
    `order_status` ENUM('Pending', 'Processing', 'Shipped', 'Delivered', 'Cancelled') DEFAULT 'Pending',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Order Items Table
CREATE TABLE IF NOT EXISTS `order_items` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `order_id` INT NOT NULL,
    `product_id` INT NOT NULL,
    `price` DECIMAL(10,2) NOT NULL,
    `quantity` INT NOT NULL,
    FOREIGN KEY (`order_id`) REFERENCES `orders`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Reviews Table
CREATE TABLE IF NOT EXISTS `reviews` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `product_id` INT NOT NULL,
    `user_id` INT NOT NULL,
    `rating` INT NOT NULL CHECK (`rating` BETWEEN 1 AND 5),
    `comment` TEXT NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Wishlist Table
CREATE TABLE IF NOT EXISTS `wishlist` (
    `user_id` INT NOT NULL,
    `product_id` INT NOT NULL,
    PRIMARY KEY (`user_id`, `product_id`),
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- SEED DATA --
INSERT INTO `admins` (`name`, `email`, `password`) VALUES
('Admin', 'admin@buttercrunch.com', '$2y$10$BQSAIky4vXSOoLz/Pi.KbePa2ZBMf.5yrBpN0AT4fJ/0xnyazdRna'); -- password: password123

INSERT INTO `categories` (`id`, `name`, `slug`, `image`, `description`) VALUES
(1, 'Butter Biscuits', 'butter-biscuits', 'butter-cat.jpg', 'Melt-in-your-mouth golden butter biscuits baked with pure creamery butter.'),
(2, 'Chocolate Cookies', 'chocolate-cookies', 'choco-cat.jpg', 'Rich cocoa infused cookies studded with real dark chocolate chunks.'),
(3, 'Nut & Oatmeal', 'nut-oatmeal', 'oat-cat.jpg', 'Wholesome oats blended with crunchy almonds and roasted hazelnuts.');

INSERT INTO `products` (`id`, `category_id`, `name`, `slug`, `description`, `ingredients`, `nutrition_facts`, `weight`, `price`, `discount_price`, `stock`, `featured`, `best_seller`, `image`) VALUES
(1, 1, 'Classic Golden Butter Delight', 'classic-golden-butter-delight', 'Handcrafted using traditional recipes with 100% real dairy butter and vanilla.', 'Wheat Flour, Pure Butter, Sugar, Vanilla Extract, Sea Salt', 'Calories: 150/biscuit, Fat: 8g, Carbs: 18g, Protein: 2g', '250g', 12.99, 9.99, 50, 1, 1, 'butter-classic.jpg'),
(2, 2, 'Triple Dark Choco Chunk', 'triple-dark-choco-chunk', 'Decadent cocoa biscuit baked with Belgian dark chocolate chips.', 'Cocoa Powder, Dark Chocolate Chunks, Flour, Brown Sugar, Milk', 'Calories: 180/biscuit, Fat: 10g, Carbs: 22g, Protein: 3g', '300g', 14.99, 12.49, 35, 1, 1, 'choco-chunk.jpg'),
(3, 3, 'Roasted Almond Oatmeal Crunch', 'roasted-almond-oatmeal-crunch', 'Fiber-rich rolled oats tossed with oven-roasted almonds and organic honey.', 'Rolled Oats, Almonds, Honey, Cinnamon, Butter, Flour', 'Calories: 130/biscuit, Fat: 6g, Carbs: 16g, Protein: 4g', '200g', 11.50, NULL, 60, 0, 1, 'almond-oat.jpg');

INSERT INTO `coupons` (`code`, `discount_percentage`, `min_order_amount`, `expiry_date`, `status`) VALUES
('DELIGHT10', 10.00, 20.00, '2027-12-31', 'active'),
('CRUNCH20', 20.00, 50.00, '2027-12-31', 'active');

-- Multiple Images Table (Product Gallery)
CREATE TABLE IF NOT EXISTS `product_images` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `product_id` INT NOT NULL,
    `image_url` VARCHAR(255) NOT NULL,
    FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Product Specifications Table
CREATE TABLE IF NOT EXISTS `product_specifications` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `product_id` INT NOT NULL,
    `spec_key` VARCHAR(100) NOT NULL,
    `spec_value` VARCHAR(255) NOT NULL,
    FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;