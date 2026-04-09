-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Apr 07, 2026 at 08:52 AM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `restaurant database`
--

-- --------------------------------------------------------

--
-- Table structure for table `delivery_orders`
--

CREATE TABLE `delivery_orders` (
  `delivery_id` int(11) NOT NULL,
  `order_id` int(11) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `delivery_address` text DEFAULT NULL,
  `delivery_charge` decimal(10,2) DEFAULT 0.00,
  `delivery_status` enum('pending','out_for_delivery','delivered','cancelled') DEFAULT 'pending',
  `delivery_time` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `delivery_orders`
--

INSERT INTO `delivery_orders` (`delivery_id`, `order_id`, `user_id`, `delivery_address`, `delivery_charge`, `delivery_status`, `delivery_time`) VALUES
(1, 4, NULL, 'jhapa', 0.00, 'pending', '2026-01-27 16:53:41'),
(2, 5, NULL, 'Birtamode', 0.00, 'pending', '2026-01-28 11:36:07'),
(3, 7, NULL, 'jhapa', 0.00, 'pending', '2026-01-28 16:18:16'),
(4, 9, NULL, 'ffff', 0.00, 'pending', '2026-01-28 16:40:20'),
(5, 10, NULL, 'Jhapa', 200.00, 'pending', '2026-01-29 10:34:14'),
(6, 11, NULL, 'Jhapa', 200.00, 'pending', '2026-01-29 10:35:26'),
(7, 12, 5, 'Kankai', 200.00, 'out_for_delivery', '2026-01-29 10:51:13'),
(8, 13, NULL, 'ffffff', 200.00, 'pending', '2026-01-29 10:58:50'),
(9, 14, NULL, 'Ranibirta', 200.00, 'pending', '2026-01-29 11:07:55'),
(10, 16, NULL, 'Jhapa', 200.00, 'pending', '2026-03-28 03:26:13'),
(11, 18, 4, 'btm', 200.00, 'out_for_delivery', '2026-04-07 06:14:48'),
(12, 20, 5, 'btm', 200.00, 'out_for_delivery', '2026-04-07 06:14:56');

-- --------------------------------------------------------

--
-- Table structure for table `inventory`
--

CREATE TABLE `inventory` (
  `inventory_id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `quantity` decimal(10,4) NOT NULL,
  `unit` varchar(20) DEFAULT NULL,
  `minimum_level` int(11) DEFAULT 10,
  `last_updated` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `item_id` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `inventory`
--

INSERT INTO `inventory` (`inventory_id`, `name`, `quantity`, `unit`, `minimum_level`, `last_updated`, `item_id`) VALUES
(1, 'Flour (All-Purpose)', 50.0000, 'kg', 10, '2026-01-06 08:43:20', NULL),
(2, 'Sugar (White)', 25.0000, 'kg', 5, '2026-01-06 08:43:20', NULL),
(3, 'Eggs', 30.0000, 'dozen', 5, '2026-01-06 08:43:20', NULL),
(4, 'Butter (Unsalted)', 10.0000, 'kg', 3, '2026-01-06 08:43:20', NULL),
(5, 'Salt (Iodized)', 10.0000, 'kg', 2, '2026-01-06 08:43:20', NULL),
(6, 'Cooking Oil (Vegetable)', 30.0000, 'liters', 5, '2026-01-06 08:43:20', NULL),
(7, 'Romaine Lettuce', 49.7200, 'heads', 10, '2026-01-21 04:15:26', NULL),
(8, 'Tomatoes (Ripe)', 19.8000, 'kg', 5, '2026-01-06 15:52:02', NULL),
(9, 'Onions (Yellow)', 14.8800, 'kg', 4, '2026-01-06 15:52:02', NULL),
(10, 'Cheese Slices (Cheddar)', 92.0000, 'slices', 20, '2026-01-06 15:52:02', NULL),
(11, 'Lemons', 5.0000, 'kg', 2, '2026-01-06 08:43:20', NULL),
(12, 'Green Onions', 1.9700, 'bunches', 1, '2026-01-20 16:02:12', NULL),
(13, 'Hamburger Buns', 96.0000, 'units', 20, '2026-01-06 15:52:02', NULL),
(14, 'Croutons', 4.9800, 'kg', 1, '2026-01-21 04:15:26', NULL),
(15, 'Noodles (Ramen Base)', 39.0000, 'kg', 10, '2026-04-01 02:05:17', NULL),
(16, 'Broth Base (Concentrate)', 14.4000, 'liters', 6, '2026-01-20 16:02:12', NULL),
(17, 'Chili Paste (Spicy Ramen)', 4.9400, 'kg', 1, '2026-01-20 16:02:12', NULL),
(18, 'Chocolate (Dark)', 8.0000, 'kg', 2, '2026-01-06 08:43:20', NULL),
(19, 'Caesar Dressing', 9.9500, 'liters', 3, '2026-01-21 04:15:26', NULL),
(20, 'Parmesan Cheese (Grated)', 4.0000, 'kg', 2, '2026-02-20 04:24:48', NULL),
(21, 'Milk (Dairy)', 29.4000, 'liters', 10, '2026-01-28 12:46:42', NULL),
(22, 'Coffee Beans (Whole)', 89.9300, 'kg', 5, '2026-04-07 06:48:53', NULL),
(23, 'Tea Bags (Black)', 500.0000, 'units', 100, '2026-01-06 08:43:20', NULL),
(24, 'Water (Bottled)', 49.8300, 'units', 10, '2026-04-07 06:48:53', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `menu_item`
--

CREATE TABLE `menu_item` (
  `item_id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `price` decimal(10,2) NOT NULL,
  `old_price` decimal(10,2) DEFAULT 0.00,
  `category` varchar(50) NOT NULL,
  `photo` varchar(255) DEFAULT NULL,
  `available` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `menu_item`
--

INSERT INTO `menu_item` (`item_id`, `name`, `description`, `price`, `old_price`, `category`, `photo`, `available`, `created_at`) VALUES
(1, 'Gundruk Dhido', 'Traditional fermented leafy greens served with thick, nutritious buckwheat or millet porridge.', 300.00, 350.00, 'nepali', 'https://images.unsplash.com/photo-1626132647523-66f5bf380027?q=80&w=400&auto=format&fit=crop', 1, '2026-01-06 07:11:48'),
(2, 'Thakali Thali (Mutton)', 'Authentic Himalayan set featuring buckwheat, black lentils, fermented greens, and spicy mutton curry.', 400.00, 460.00, 'thakali', 'https://images.unsplash.com/photo-1546833999-b9f581a1996d?q=80&w=400&auto=format&fit=crop', 1, '2026-01-06 07:13:04'),
(3, 'Mixed Chowmin', 'Savory stir-fried noodles tossed with fresh seasonal vegetables and tender shredded chicken.', 100.00, 150.00, 'lunch', 'https://images.unsplash.com/photo-1585032226651-759b368d7246?q=80&w=400&auto=format&fit=crop', 1, '2026-01-06 07:13:57'),
(4, 'Vegetable MoMo', 'Hand-crafted steamed dumplings filled with a blend of finely chopped garden vegetables and spices.', 90.00, 120.00, 'lunch', 'https://images.unsplash.com/photo-1625220194771-7ebdea0b70b9?q=80&w=400&auto=format&fit=crop', 1, '2026-01-06 07:15:03'),
(5, 'Veg Spring Rolls', 'Golden crispy fried rolls stuffed with seasoned glass noodles and julienned vegetables', 200.00, 225.00, 'chinese', 'images/menus/menu_69cc7647551a18.42570124.jpeg', 1, '2026-01-06 07:16:37'),
(6, 'Paneer Butter Masala', 'Soft cottage cheese cubes simmered in a rich, velvety tomato and butter-based aromatic gravy.', 140.00, 175.00, 'indian', 'https://images.unsplash.com/photo-1631452180519-c014fe946bc7?q=80&w=400&auto=format&fit=crop', 1, '2026-01-06 07:18:14'),
(7, 'Chicken Biryani', 'Fragrant long-grain basmati rice layered with saffron and succulent pieces of slow-cooked spiced chicken.', 350.00, 400.00, 'indian', 'images/menus/menu_69cc77a1568a13.17836903.jpeg', 1, '2026-01-06 07:19:17'),
(8, 'Samosa Chat', 'Tangy street snack featuring crushed samosas topped with spicy chickpeas, yogurt, and tamarind chutney.', 150.00, 200.00, 'snacks', 'images/menus/menu_69cc77f372cc58.77716444.jpeg', 1, '2026-01-06 07:20:41'),
(9, 'Aaloo Tiki', 'Spiced, pan-fried crispy potato patties served with refreshing handmade mint and coriander chutney.', 200.00, 225.00, 'snacks', 'https://images.unsplash.com/photo-1589647363585-f4a7d3877b10?q=80&w=400&auto=format&fit=crop', 1, '2026-01-06 07:21:45'),
(10, 'Chicken Thukpa', 'A hearty Himalayan noodle soup served with pulled chicken, fresh seasonal vegetables, and a flavorful, spiced broth.', 250.00, 280.00, 'lunch', 'https://images.unsplash.com/photo-1582878826629-29b7ad1cdc43?q=80&w=400&auto=format&fit=crop', 1, '2026-01-06 07:23:24'),
(11, 'Thakali Veg Thali', 'A traditional balanced platter featuring aromatic Basmati rice, black lentil soup (daal), fermented leafy greens (gundruk), spicy potato stir-fry, and homemade tomato chutney.', 200.00, 220.00, 'thakali', 'https://images.unsplash.com/photo-1546833999-b9f581a1996d?q=80&w=400&auto=format&fit=crop', 1, '2026-01-06 07:25:25'),
(12, 'Thakali Chicken Thali', 'The ultimate Thakali experience featuring local-style chicken curry cooked in traditional spices, served with rice, lentils, and assorted Himalayan sides.', 300.00, 340.00, 'thakali', 'https://images.unsplash.com/photo-1589302168068-964664d93dc0?q=80&w=400&auto=format&fit=crop', 1, '2026-01-06 07:26:39'),
(13, 'Veg Biryani', 'A fragrant and colorful Basmati rice dish cooked with assorted garden vegetables, aromatic saffron, and a blend of traditional Indian spices. Served with creamy raita.', 250.00, 280.00, 'indian', 'https://images.unsplash.com/photo-1543339308-43e59d6b73a6?q=80&w=400&auto=format&fit=crop', 1, '2026-01-06 07:28:33'),
(14, 'Masala Tea', 'Traditional Himalayan milk tea slow-brewed with fresh ginger, green cardamom, and cinnamon.', 80.00, 100.00, 'drinks', 'https://images.unsplash.com/photo-1561336313-0bd5e0b27ec8?q=80&w=400&auto=format&fit=crop', 1, '2026-01-06 07:33:34'),
(15, 'Mango Lassi', 'Refreshing chilled yogurt drink blended with ripe tropical mango pulp and a touch of honey.', 180.00, 200.00, 'drinks', 'images/menus/menu_69cc7828b6c4a8.47208376.jpeg', 1, '2026-01-06 07:34:45'),
(16, 'Black Coffee', 'A bold and aromatic cup of freshly brewed black coffee made from premium roasted coffee beans. Served without milk or sugar to preserve its rich flavor, natural bitterness, and energizing aroma. Perfect for true coffee lovers who enjoy a strong and authentic coffee experience.', 100.00, 120.00, 'drinks', 'https://images.unsplash.com/photo-1514432324607-a09d9b4aefdd?q=80&w=400&auto=format&fit=crop', 1, '2026-01-06 07:38:26'),
(17, 'Milk Coffee', 'A smooth and comforting blend of freshly brewed coffee mixed with warm milk for a creamy and balanced taste. Lightly frothy and rich in flavor, this milk coffee is perfect for those who prefer a softer, mellow coffee experience with a touch of natural sweetness.', 200.00, 220.00, 'drinks', 'https://images.unsplash.com/photo-1541167760496-1628856ab772?q=80&w=400&auto=format&fit=crop', 1, '2026-01-06 07:39:55');

-- --------------------------------------------------------

--
-- Table structure for table `messages`
--

CREATE TABLE `messages` (
  `message_id` int(11) NOT NULL,
  `sender_id` int(11) NOT NULL,
  `sender_role` enum('admin','staff','customer') NOT NULL,
  `receiver_id` int(11) DEFAULT NULL,
  `receiver_role` enum('admin','staff','customer','all') NOT NULL,
  `message` text NOT NULL,
  `reply_to` int(11) DEFAULT NULL,
  `status` enum('sent','read','replied') DEFAULT 'sent',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `orders`
--

CREATE TABLE `orders` (
  `order_id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `table_id` int(11) DEFAULT NULL,
  `order_type` enum('dine-in','delivery') NOT NULL,
  `order_time` timestamp NOT NULL DEFAULT current_timestamp(),
  `status` enum('pending','served','cancelled') DEFAULT 'pending',
  `kitchen_status` enum('accepted','preparing','dispatched') DEFAULT 'accepted',
  `payment_status` enum('unpaid','paid','refunded') DEFAULT 'unpaid',
  `payment_id` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `orders`
--

INSERT INTO `orders` (`order_id`, `user_id`, `table_id`, `order_type`, `order_time`, `status`, `kitchen_status`, `payment_status`, `payment_id`) VALUES
(1, 1, 3, 'dine-in', '2026-01-27 16:29:01', 'served', 'accepted', 'unpaid', NULL),
(2, 1, NULL, 'delivery', '2026-01-27 16:29:39', 'served', '', 'unpaid', NULL),
(3, 2, 3, 'dine-in', '2026-01-27 16:53:15', 'served', '', 'unpaid', NULL),
(4, 2, NULL, 'delivery', '2026-01-27 16:53:41', 'served', '', 'unpaid', NULL),
(5, 1, NULL, 'delivery', '2026-01-28 11:36:07', 'served', 'accepted', 'unpaid', NULL),
(6, 1, 1, 'dine-in', '2026-01-28 12:46:42', 'served', 'accepted', 'unpaid', NULL),
(7, 1, NULL, 'delivery', '2026-01-28 16:18:16', 'served', 'accepted', 'unpaid', NULL),
(8, 4, 1, 'dine-in', '2026-01-28 16:29:35', 'pending', 'accepted', 'unpaid', NULL),
(9, 1, NULL, 'delivery', '2026-01-28 16:40:20', 'served', 'accepted', 'unpaid', NULL),
(10, 1, NULL, 'delivery', '2026-01-29 10:34:14', 'served', 'accepted', 'unpaid', NULL),
(11, 1, NULL, 'delivery', '2026-01-29 10:35:26', 'served', 'accepted', 'unpaid', NULL),
(12, 1, NULL, 'delivery', '2026-01-29 10:41:07', 'served', 'accepted', 'unpaid', NULL),
(13, 1, NULL, 'delivery', '2026-01-29 10:58:50', 'served', 'accepted', 'unpaid', NULL),
(14, 6, NULL, 'delivery', '2026-01-29 11:07:55', 'served', '', 'unpaid', NULL),
(15, 7, 5, 'dine-in', '2026-03-28 03:24:16', 'served', 'accepted', 'unpaid', NULL),
(16, 7, NULL, 'delivery', '2026-03-28 03:26:13', 'served', 'accepted', 'unpaid', NULL),
(17, 7, 1, 'dine-in', '2026-04-01 01:24:15', 'served', '', 'unpaid', NULL),
(18, 7, NULL, 'delivery', '2026-04-01 01:26:32', 'served', 'dispatched', 'unpaid', NULL),
(19, 7, 3, 'dine-in', '2026-04-01 01:27:13', 'served', 'accepted', 'unpaid', NULL),
(20, 7, NULL, 'delivery', '2026-04-07 06:10:51', 'served', '', 'unpaid', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `order_items`
--

CREATE TABLE `order_items` (
  `order_item_id` int(11) NOT NULL,
  `order_id` int(11) DEFAULT NULL,
  `item_id` int(11) DEFAULT NULL,
  `quantity` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `order_items`
--

INSERT INTO `order_items` (`order_item_id`, `order_id`, `item_id`, `quantity`) VALUES
(1, 1, 12, 1),
(2, 1, 5, 1),
(3, 2, 8, 1),
(4, 3, 16, 1),
(5, 4, 9, 1),
(6, 5, 16, 1),
(7, 6, 17, 1),
(8, 7, 16, 1),
(9, 8, 9, 1),
(10, 9, 9, 1),
(11, 10, 9, 1),
(12, 11, 9, 1),
(13, 12, 8, 1),
(14, 13, 16, 1),
(15, 14, 8, 1),
(16, 15, 9, 1),
(17, 16, 5, 1),
(18, 17, 5, 1),
(19, 18, 16, 1),
(20, 19, 7, 1),
(21, 20, 14, 1);

-- --------------------------------------------------------

--
-- Table structure for table `payments`
--

CREATE TABLE `payments` (
  `payment_id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `order_id` int(11) DEFAULT NULL,
  `order_ids` text DEFAULT NULL,
  `amount` decimal(10,2) DEFAULT NULL,
  `payment_method` varchar(50) DEFAULT NULL,
  `pidx` varchar(255) DEFAULT NULL,
  `status` varchar(50) DEFAULT 'pending',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `payments`
--

INSERT INTO `payments` (`payment_id`, `user_id`, `order_id`, `order_ids`, `amount`, `payment_method`, `pidx`, `status`, `created_at`) VALUES
(1, 42, NULL, '56,55,54', 580.00, 'khalti', NULL, 'pending', '2026-01-21 01:40:25'),
(2, 42, NULL, '58,56,55,54', 780.00, 'khalti', NULL, 'pending', '2026-01-21 01:41:25'),
(3, 42, NULL, '58,56,55,54', 780.00, 'khalti', NULL, 'pending', '2026-01-21 01:45:01'),
(4, 42, NULL, '59,58,56,55,54', 930.00, 'khalti', NULL, 'pending', '2026-01-21 01:45:07'),
(5, 42, 59, NULL, 150.00, 'khalti', '9g49Qaq3ap2DUsHyXFt3YQ', 'Completed', '2026-01-21 01:46:58'),
(6, 42, 60, NULL, 80.00, 'khalti', 'p9QiM2TXVzbavfr6u9CW5Y', 'Completed', '2026-01-21 04:15:58'),
(7, 43, 64, NULL, 350.00, 'khalti', 'Gr2tGoGhyx4FZ6crkjJr3U', 'Completed', '2026-01-21 04:19:44'),
(8, 44, 67, NULL, 200.00, 'khalti', 'fconvRpPxuZTzcoqsGNRDe', 'Completed', '2026-01-21 04:52:47'),
(9, 44, 66, NULL, 280.00, 'khalti', 'TRLqf5eQ6bPhB86MEzo4Lh', 'Completed', '2026-01-21 05:04:42'),
(10, 45, 70, NULL, 500.00, 'khalti', 'UJYsCmPqBKuGdiyCBJ44Yk', 'Completed', '2026-01-21 05:10:30'),
(11, 45, 71, NULL, 200.00, 'khalti', 'PUNavnmd6YmfMNbXud6zSb', 'Completed', '2026-01-21 05:51:24'),
(12, 42, 63, NULL, 100.00, 'khalti', 'Zf5jrvpUAktKETtcntLPKn', 'Completed', '2026-01-21 11:27:30'),
(13, 7, 49, NULL, 400.00, 'khalti', 'YgXv63Puh75EEEiGw8kUSL', 'Completed', '2026-01-22 04:58:31'),
(14, 46, 73, NULL, 200.00, 'khalti', 'AB3nBtkd5MQzTkXDFFdhiK', 'Completed', '2026-01-27 07:55:52'),
(15, 7, 26, NULL, 200.00, 'khalti', 'CjARKHLwUMgCs4iPF55qf5', 'Completed', '2026-01-27 16:13:28'),
(16, 7, 25, NULL, 500.00, 'khalti', 'codzVAi2id6YGK7Zvi8oUM', 'Completed', '2026-01-27 16:15:18'),
(17, 7, 22, NULL, 200.00, 'khalti', 'yRRHijGykhJBnsHA7AkM2a', 'Completed', '2026-01-27 16:16:16'),
(18, 2, NULL, '4,3', 300.00, 'khalti', 'Ss8xrbmaD7yNeVU3tyvNXd', 'completed', '2026-01-27 16:54:15'),
(19, 1, NULL, '2,1', 650.00, 'khalti', 'qHgFpztDwWnQdZDjoyge7F', 'completed', '2026-01-28 11:28:45'),
(20, 1, NULL, '5', 100.00, 'khalti', 'sJqC2sJzVnqfN88JveNGRb', 'completed', '2026-01-28 11:36:33'),
(21, 1, NULL, '6', 200.00, 'khalti', 'BUiiRAy5pJdgaAKqHb8HQD', 'completed', '2026-01-28 12:57:26'),
(22, 1, NULL, '7', 100.00, 'khalti', 'ZaxuJBhNH59zDdfD4cVyhm', 'completed', '2026-01-28 16:27:07'),
(23, 1, NULL, '9', 200.00, 'khalti', 'wV97VYDFBYgEk5S2hX4Wz6', 'completed', '2026-01-28 16:40:44'),
(24, 1, NULL, '11,10', 800.00, 'khalti', '83PrtVhPXCWoZZ8ghDMaxm', 'completed', '2026-01-29 10:36:02'),
(25, 1, NULL, '12', 350.00, 'khalti', 'AF28bn6GcwyuPNfxZucAuA', 'completed', '2026-01-29 10:41:37'),
(26, 1, NULL, '13,12', 650.00, 'khalti', 'sdabgJ8H9pyoSfg8KVbssh', 'completed', '2026-01-29 10:59:32'),
(27, 6, NULL, '14', 350.00, 'khalti', 'NZF9W3XgNTkiMmGYn7Wz2F', 'completed', '2026-01-29 11:08:28'),
(28, 7, NULL, '15', 200.00, 'khalti', 'TtjDBVgMro2jwin9DWbmnY', 'completed', '2026-03-28 03:25:27'),
(29, 7, NULL, '16', 400.00, 'khalti', 'bzmVDN9Ktr2KepAHCGL3gJ', 'completed', '2026-03-28 03:26:54'),
(30, 7, NULL, '17', 200.00, 'khalti', 'LrHmdAUZqxmsCzL9eyFpvR', 'completed', '2026-04-01 01:25:35'),
(31, 7, NULL, '19,18', 650.00, 'khalti', 'EAcEttZc8hC54SD7koqZJJ', 'completed', '2026-04-01 01:28:02'),
(32, 7, NULL, '20', 280.00, 'khalti', '5zKncuG3GK4xFMKLv7fVaU', 'completed', '2026-04-07 06:11:33'),
(33, 7, NULL, '20,18', 580.00, 'khalti', '7CUSBYJ7cnwSsEbvg2LCNZ', 'completed', '2026-04-07 06:26:39');

--
-- Triggers `payments`
--
DELIMITER $$
CREATE TRIGGER `trg_payment_completed` AFTER UPDATE ON `payments` FOR EACH ROW BEGIN
    IF NEW.status = 'completed' AND OLD.status != 'completed' THEN
        UPDATE orders 
        SET payment_status = 'paid',
            payment_id = NEW.payment_id
        WHERE order_id = NEW.order_id;
    END IF;
    
    IF NEW.status = 'refunded' AND OLD.status != 'refunded' THEN
        UPDATE orders 
        SET payment_status = 'refunded'
        WHERE order_id = NEW.order_id;
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `recipes`
--

CREATE TABLE `recipes` (
  `recipe_id` int(11) NOT NULL,
  `item_id` int(11) NOT NULL,
  `inventory_id` int(11) NOT NULL,
  `quantity_used` decimal(10,2) NOT NULL,
  `unit_used` varchar(20) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `recipes`
--

INSERT INTO `recipes` (`recipe_id`, `item_id`, `inventory_id`, `quantity_used`, `unit_used`) VALUES
(1, 2, 13, 1.00, 'unit'),
(2, 2, 10, 2.00, 'slices'),
(3, 2, 8, 0.05, 'kg'),
(4, 2, 7, 0.02, 'heads'),
(5, 2, 9, 0.03, 'kg'),
(6, 1, 15, 0.15, 'kg'),
(7, 1, 16, 0.20, 'liters'),
(8, 1, 17, 0.02, 'kg'),
(9, 1, 12, 0.01, 'bunches'),
(10, 3, 7, 0.20, 'heads'),
(11, 3, 19, 0.05, 'liters'),
(12, 3, 20, 0.01, 'kg'),
(13, 3, 14, 0.02, 'kg'),
(14, 4, 1, 0.05, 'kg'),
(15, 4, 2, 0.03, 'kg'),
(16, 4, 3, 0.08, 'dozen'),
(17, 4, 18, 0.10, 'kg'),
(18, 4, 4, 0.02, 'kg'),
(19, 16, 22, 0.50, 'kg'),
(20, 16, 24, 0.01, 'units'),
(21, 17, 22, 0.01, 'kg'),
(22, 17, 21, 0.10, 'liters'),
(23, 17, 24, 0.01, 'units'),
(24, 16, 22, 20.00, 'kg');

-- --------------------------------------------------------

--
-- Table structure for table `reservations`
--

CREATE TABLE `reservations` (
  `reservation_id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `table_id` int(11) DEFAULT NULL,
  `reservation_date` date NOT NULL,
  `reservation_time` time NOT NULL,
  `party_size` int(11) DEFAULT NULL,
  `status` enum('pending','confirmed','cancelled') DEFAULT 'pending'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `reservations`
--

INSERT INTO `reservations` (`reservation_id`, `user_id`, `table_id`, `reservation_date`, `reservation_time`, `party_size`, `status`) VALUES
(1, 7, 1, '2026-01-12', '21:30:00', 5, ''),
(2, 32, 3, '2026-01-11', '08:50:00', 5, 'confirmed');

-- --------------------------------------------------------

--
-- Table structure for table `tables`
--

CREATE TABLE `tables` (
  `table_id` int(11) NOT NULL,
  `capacity` int(11) NOT NULL,
  `status` enum('available','reserved','occupied') DEFAULT 'available'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `tables`
--

INSERT INTO `tables` (`table_id`, `capacity`, `status`) VALUES
(1, 20, 'available'),
(3, 5, 'available'),
(4, 15, 'available'),
(5, 10, 'available');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `user_id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('admin','staff','delivery','customer') NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `phone` varchar(20) DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `firstname` varchar(255) DEFAULT NULL,
  `lastname` varchar(255) DEFAULT NULL,
  `staff_status` enum('pending','approved','rejected') DEFAULT 'pending'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`user_id`, `username`, `password`, `role`, `created_at`, `phone`, `address`, `firstname`, `lastname`, `staff_status`) VALUES
(1, 'ShameerKharel', '$2y$10$VV/c8Y0bCxhTHF97nWZqnetvMKDE3eTcx9hrqjNAxcN125efP0aT6', 'customer', '2026-01-27 16:37:06', '9804989691', 'Taplejung', 'Shameer', 'Kharel', 'pending'),
(2, 'BalenShah', '$2y$10$S4yhsPg57Fsgj2AjImS/oOf6R2V4UkQDY0zAJDQmy7m.FbpbbVvIa', 'customer', '2026-01-27 16:52:47', '9804989691', 'Jhapa', 'Balen ', 'Shah', 'pending'),
(3, 'Pawan123', '$2y$10$6hykhrjgLLmutznofCeqne5CYxBeD0dwt.lkXnZ9/csYad8DWxRzO', 'admin', '2026-01-28 14:47:29', '9804989691', 'Taplejung', 'Pawan', 'Bhandari', 'pending'),
(4, 'Saugat_Ghimire', '$2y$10$.FMo2LiJllB1rg7ocHSDy.WvuJk78TJQAiSBZuegyAlxSKhw9cp5m', 'staff', '2026-01-28 15:35:32', '9804989691', 'Jhapa', 'Saugat', 'Ghimire', 'approved'),
(5, 'Samyog_Koirala', '$2y$10$pRqiKSEAqYuNInDjE9QJqujHCxcZCy4SG0/nj2f9WznbPgw1QML3y', 'staff', '2026-01-29 10:46:03', '9804989691', 'Jhapa', 'Samyog', 'Koirala', 'approved'),
(6, 'Rikesh_Khadka', '$2y$10$upT.o6dADL0G8xumXM8MMu4TDMxIGT1TWDN/BgbXhusidryk/M6Na', 'customer', '2026-01-29 11:07:28', '9804989691', 'Jhapa', 'Rikesh ', 'Khadka', 'pending'),
(7, 'Abhiyan123', '$2y$10$mM3ycdrrk0e9uHyD/TaJHuTTh88p6Hn1mX2ycwMwJzgFmqLp/ppg6', 'customer', '2026-03-28 03:22:34', '9804989691', 'Jhapa', 'Abhiyan ', 'Sharma', 'pending');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `delivery_orders`
--
ALTER TABLE `delivery_orders`
  ADD PRIMARY KEY (`delivery_id`),
  ADD KEY `order_id` (`order_id`),
  ADD KEY `staff_id` (`user_id`);

--
-- Indexes for table `inventory`
--
ALTER TABLE `inventory`
  ADD PRIMARY KEY (`inventory_id`),
  ADD KEY `item_id` (`item_id`);

--
-- Indexes for table `menu_item`
--
ALTER TABLE `menu_item`
  ADD PRIMARY KEY (`item_id`);

--
-- Indexes for table `messages`
--
ALTER TABLE `messages`
  ADD PRIMARY KEY (`message_id`);

--
-- Indexes for table `orders`
--
ALTER TABLE `orders`
  ADD PRIMARY KEY (`order_id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `table_id` (`table_id`),
  ADD KEY `fk_orders_payment_id` (`payment_id`),
  ADD KEY `idx_orders_payment_status` (`payment_status`);

--
-- Indexes for table `order_items`
--
ALTER TABLE `order_items`
  ADD PRIMARY KEY (`order_item_id`),
  ADD KEY `order_id` (`order_id`),
  ADD KEY `item_id` (`item_id`);

--
-- Indexes for table `payments`
--
ALTER TABLE `payments`
  ADD PRIMARY KEY (`payment_id`),
  ADD KEY `order_id` (`order_id`),
  ADD KEY `idx_payments_user` (`user_id`),
  ADD KEY `idx_payments_status` (`status`),
  ADD KEY `idx_payments_created` (`created_at`);

--
-- Indexes for table `recipes`
--
ALTER TABLE `recipes`
  ADD PRIMARY KEY (`recipe_id`),
  ADD KEY `item_id` (`item_id`),
  ADD KEY `inventory_id` (`inventory_id`);

--
-- Indexes for table `reservations`
--
ALTER TABLE `reservations`
  ADD PRIMARY KEY (`reservation_id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `table_id` (`table_id`);

--
-- Indexes for table `tables`
--
ALTER TABLE `tables`
  ADD PRIMARY KEY (`table_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`user_id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `delivery_orders`
--
ALTER TABLE `delivery_orders`
  MODIFY `delivery_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT for table `inventory`
--
ALTER TABLE `inventory`
  MODIFY `inventory_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=25;

--
-- AUTO_INCREMENT for table `menu_item`
--
ALTER TABLE `menu_item`
  MODIFY `item_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=18;

--
-- AUTO_INCREMENT for table `messages`
--
ALTER TABLE `messages`
  MODIFY `message_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `orders`
--
ALTER TABLE `orders`
  MODIFY `order_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=21;

--
-- AUTO_INCREMENT for table `order_items`
--
ALTER TABLE `order_items`
  MODIFY `order_item_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=22;

--
-- AUTO_INCREMENT for table `payments`
--
ALTER TABLE `payments`
  MODIFY `payment_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=34;

--
-- AUTO_INCREMENT for table `recipes`
--
ALTER TABLE `recipes`
  MODIFY `recipe_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=25;

--
-- AUTO_INCREMENT for table `reservations`
--
ALTER TABLE `reservations`
  MODIFY `reservation_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `tables`
--
ALTER TABLE `tables`
  MODIFY `table_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `user_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `delivery_orders`
--
ALTER TABLE `delivery_orders`
  ADD CONSTRAINT `delivery_orders_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders` (`order_id`),
  ADD CONSTRAINT `delivery_orders_ibfk_staff_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`);

--
-- Constraints for table `inventory`
--
ALTER TABLE `inventory`
  ADD CONSTRAINT `inventory_ibfk_1` FOREIGN KEY (`item_id`) REFERENCES `menu` (`item_id`);

--
-- Constraints for table `orders`
--
ALTER TABLE `orders`
  ADD CONSTRAINT `fk_orders_payment_id` FOREIGN KEY (`payment_id`) REFERENCES `payments` (`payment_id`),
  ADD CONSTRAINT `orders_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`),
  ADD CONSTRAINT `orders_ibfk_2` FOREIGN KEY (`table_id`) REFERENCES `tables` (`table_id`);

--
-- Constraints for table `order_items`
--
ALTER TABLE `order_items`
  ADD CONSTRAINT `order_items_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders` (`order_id`);

--
-- Constraints for table `payments`
--
ALTER TABLE `payments`
  ADD CONSTRAINT `payments_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `payments_ibfk_2` FOREIGN KEY (`order_id`) REFERENCES `orders` (`order_id`) ON DELETE SET NULL;

--
-- Constraints for table `recipes`
--
ALTER TABLE `recipes`
  ADD CONSTRAINT `recipes_ibfk_1` FOREIGN KEY (`item_id`) REFERENCES `menu_item` (`item_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `recipes_ibfk_2` FOREIGN KEY (`inventory_id`) REFERENCES `inventory` (`inventory_id`) ON DELETE CASCADE;

--
-- Constraints for table `reservations`
--
ALTER TABLE `reservations`
  ADD CONSTRAINT `reservations_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`),
  ADD CONSTRAINT `reservations_ibfk_2` FOREIGN KEY (`table_id`) REFERENCES `tables` (`table_id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
