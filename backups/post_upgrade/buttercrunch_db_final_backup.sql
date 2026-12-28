-- MariaDB dump 10.19  Distrib 10.4.32-MariaDB, for Win64 (AMD64)
--
-- Host: localhost    Database: buttercrunch_db
-- ------------------------------------------------------
-- Server version	10.4.32-MariaDB

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Table structure for table `admins`
--

DROP TABLE IF EXISTS `admins`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `admins` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `avatar` varchar(255) DEFAULT 'default-avatar.jpg',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `admins`
--

LOCK TABLES `admins` WRITE;
/*!40000 ALTER TABLE `admins` DISABLE KEYS */;
INSERT INTO `admins` VALUES (5,'Admin','admin@buttercrunch.com','$2y$10$vODLhty5RJ6Wd2yxOJ/zWe3AIysxykQ2GDbo0TDbw01Dlo9wPxXzy','default-avatar.jpg','2026-07-31 06:08:23');
/*!40000 ALTER TABLE `admins` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `bc_addresses`
--

DROP TABLE IF EXISTS `bc_addresses`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bc_addresses` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `label` varchar(40) NOT NULL,
  `recipient` varchar(100) NOT NULL,
  `phone` varchar(20) NOT NULL,
  `street` varchar(240) NOT NULL,
  `city` varchar(80) NOT NULL,
  `postal` varchar(16) NOT NULL,
  `is_default` tinyint(4) NOT NULL DEFAULT 0,
  `landmark` varchar(150) DEFAULT NULL,
  `state` varchar(80) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`,`is_default`),
  CONSTRAINT `bc_addresses_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bc_addresses`
--

LOCK TABLES `bc_addresses` WRITE;
/*!40000 ALTER TABLE `bc_addresses` DISABLE KEYS */;
INSERT INTO `bc_addresses` VALUES (1,2,'Home','varundodiya','9725358466','Surat,Gujarat, surat 395006','surat','394190',0,'','Gujarat');
/*!40000 ALTER TABLE `bc_addresses` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `bc_admin_access`
--

DROP TABLE IF EXISTS `bc_admin_access`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bc_admin_access` (
  `admin_id` int(11) NOT NULL,
  `role` varchar(40) NOT NULL,
  `mfa_cipher` text DEFAULT NULL,
  PRIMARY KEY (`admin_id`),
  CONSTRAINT `bc_admin_access_ibfk_1` FOREIGN KEY (`admin_id`) REFERENCES `admins` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bc_admin_access`
--

LOCK TABLES `bc_admin_access` WRITE;
/*!40000 ALTER TABLE `bc_admin_access` DISABLE KEYS */;
INSERT INTO `bc_admin_access` VALUES (5,'Super Admin',NULL);
/*!40000 ALTER TABLE `bc_admin_access` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `bc_audit`
--

DROP TABLE IF EXISTS `bc_audit`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bc_audit` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `admin_id` int(11) NOT NULL,
  `role` varchar(40) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `action` varchar(50) NOT NULL,
  `reason` varchar(500) NOT NULL,
  `changes` text NOT NULL,
  `reference` char(24) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `reference` (`reference`),
  KEY `user_id` (`user_id`,`created_at`),
  KEY `action` (`action`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bc_audit`
--

LOCK TABLES `bc_audit` WRITE;
/*!40000 ALTER TABLE `bc_audit` DISABLE KEYS */;
/*!40000 ALTER TABLE `bc_audit` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `bc_banners`
--

DROP TABLE IF EXISTS `bc_banners`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bc_banners` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(160) NOT NULL,
  `subtitle` varchar(280) DEFAULT NULL,
  `badge_text` varchar(60) DEFAULT NULL,
  `cta_text` varchar(50) DEFAULT 'Shop Now',
  `cta_link` varchar(200) DEFAULT 'products.php',
  `secondary_cta_text` varchar(50) DEFAULT 'Explore Collection',
  `secondary_cta_link` varchar(200) DEFAULT 'products.php?featured=1',
  `image` varchar(255) NOT NULL,
  `theme` varchar(20) DEFAULT 'warm',
  `sort_order` int(11) DEFAULT 0,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bc_banners`
--

LOCK TABLES `bc_banners` WRITE;
/*!40000 ALTER TABLE `bc_banners` DISABLE KEYS */;
INSERT INTO `bc_banners` VALUES (1,'Artisan Butter Biscuits, Baked to Golden Perfection.','Crafted in small batches with pure creamery butter, slow-roasted nuts, and rich couverture chocolate.','FRESH FROM THE OVEN','Shop Now','products.php','Explore Collection','products.php?featured=1','prod_1786423271_110.webp','warm',1,1,'2026-12-15 18:11:18'),(2,'Velvety Dark Cocoa & Roasted Crunch.','Discover our bestseller chocolate chip and classic golden cookies sealed in aroma-lock tins.','SIGNATURE SERIES','Shop Bestsellers','products.php?best_seller=1','View All Flavours','products.php','prod_1786422567_567.webp','dark',2,1,'2026-12-15 18:11:18');
/*!40000 ALTER TABLE `bc_banners` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `bc_cart_items`
--

DROP TABLE IF EXISTS `bc_cart_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bc_cart_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `variant_id` int(11) NOT NULL DEFAULT 0,
  `quantity` int(11) NOT NULL DEFAULT 1,
  `selected` tinyint(1) NOT NULL DEFAULT 1,
  `unit_price` decimal(10,2) NOT NULL,
  `gift_wrap` tinyint(1) NOT NULL DEFAULT 0,
  `gift_message` varchar(255) DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cart_item` (`user_id`,`product_id`,`variant_id`),
  KEY `fk_ci_prod` (`product_id`),
  CONSTRAINT `fk_ci_prod` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ci_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bc_cart_items`
--

LOCK TABLES `bc_cart_items` WRITE;
/*!40000 ALTER TABLE `bc_cart_items` DISABLE KEYS */;
INSERT INTO `bc_cart_items` VALUES (5,13,26,0,1,1,1.00,0,NULL,'2026-12-16 18:24:28');
/*!40000 ALTER TABLE `bc_cart_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `bc_credit_ledger`
--

DROP TABLE IF EXISTS `bc_credit_ledger`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bc_credit_ledger` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `amount` decimal(12,2) NOT NULL,
  `reason` varchar(500) NOT NULL,
  `reference` varchar(60) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `reference` (`reference`),
  KEY `user_id` (`user_id`,`id`),
  CONSTRAINT `bc_credit_ledger_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bc_credit_ledger`
--

LOCK TABLES `bc_credit_ledger` WRITE;
/*!40000 ALTER TABLE `bc_credit_ledger` DISABLE KEYS */;
/*!40000 ALTER TABLE `bc_credit_ledger` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `bc_credit_requests`
--

DROP TABLE IF EXISTS `bc_credit_requests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bc_credit_requests` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `amount` decimal(12,2) NOT NULL,
  `reason` varchar(500) NOT NULL,
  `requested_by` int(11) NOT NULL,
  `reviewed_by` int(11) DEFAULT NULL,
  `status` varchar(16) NOT NULL DEFAULT 'Pending',
  `request_key` char(32) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `request_key` (`request_key`),
  KEY `user_id` (`user_id`,`id`),
  KEY `status` (`status`,`id`),
  CONSTRAINT `bc_credit_requests_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bc_credit_requests`
--

LOCK TABLES `bc_credit_requests` WRITE;
/*!40000 ALTER TABLE `bc_credit_requests` DISABLE KEYS */;
/*!40000 ALTER TABLE `bc_credit_requests` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `bc_customer`
--

DROP TABLE IF EXISTS `bc_customer`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bc_customer` (
  `user_id` int(11) NOT NULL,
  `status` varchar(16) NOT NULL DEFAULT 'Active',
  `membership` varchar(20) NOT NULL DEFAULT 'Free',
  `tag` varchar(100) NOT NULL DEFAULT '',
  `purchase_locked` tinyint(4) NOT NULL DEFAULT 0,
  `cod_locked` tinyint(4) NOT NULL DEFAULT 0,
  `review_locked` tinyint(4) NOT NULL DEFAULT 0,
  `coupon_locked` tinyint(4) NOT NULL DEFAULT 0,
  `max_items` int(11) NOT NULL DEFAULT 0,
  `max_order` decimal(10,2) NOT NULL DEFAULT 0.00,
  `marketing` tinyint(4) NOT NULL DEFAULT 0,
  `session_version` int(11) NOT NULL DEFAULT 0,
  `last_seen` datetime DEFAULT NULL,
  `last_login` datetime DEFAULT NULL,
  PRIMARY KEY (`user_id`),
  KEY `status` (`status`),
  KEY `membership` (`membership`),
  KEY `last_seen` (`last_seen`),
  CONSTRAINT `bc_customer_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bc_customer`
--

LOCK TABLES `bc_customer` WRITE;
/*!40000 ALTER TABLE `bc_customer` DISABLE KEYS */;
INSERT INTO `bc_customer` VALUES (2,'Active','Free','',0,0,0,0,0,0.00,0,0,'2026-12-01 10:30:51','2026-12-01 10:30:51'),(8,'Active','Free','',0,0,0,0,0,0.00,0,0,NULL,NULL);
/*!40000 ALTER TABLE `bc_customer` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `bc_feedback`
--

DROP TABLE IF EXISTS `bc_feedback`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bc_feedback` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `name` varchar(100) NOT NULL,
  `email` varchar(120) DEFAULT NULL,
  `rating` tinyint(4) NOT NULL DEFAULT 5,
  `category` varchar(60) DEFAULT 'Store Experience',
  `message` text NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bc_feedback`
--

LOCK TABLES `bc_feedback` WRITE;
/*!40000 ALTER TABLE `bc_feedback` DISABLE KEYS */;
/*!40000 ALTER TABLE `bc_feedback` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `bc_history`
--

DROP TABLE IF EXISTS `bc_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bc_history` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `person` int(11) NOT NULL,
  `actor` int(11) NOT NULL,
  `event` varchar(40) NOT NULL,
  `detail` text NOT NULL,
  `happened` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `person` (`person`,`id`)
) ENGINE=InnoDB AUTO_INCREMENT=25 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bc_history`
--

LOCK TABLES `bc_history` WRITE;
/*!40000 ALTER TABLE `bc_history` DISABLE KEYS */;
INSERT INTO `bc_history` VALUES (1,6,5,'active','','2026-12-15 14:58:40'),(2,2,0,'Customer login','','2026-12-15 15:26:33'),(3,2,0,'Customer login','','2026-12-15 15:27:06'),(4,2,0,'Customer login','','2026-12-15 18:43:48'),(5,2,5,'active','congratulations','2026-12-15 18:49:55'),(6,2,0,'Customer login','','2026-12-15 18:50:07'),(7,2,5,'note','hiiii','2026-12-15 19:27:54'),(8,2,5,'vip','','2026-12-15 19:28:48'),(9,2,5,'blocked','b','2026-12-15 19:31:18'),(10,2,5,'active','','2026-12-15 19:31:56'),(11,2,0,'Customer login','','2026-12-15 19:32:00'),(12,2,0,'Customer login','','2026-12-16 11:53:09'),(13,2,5,'Notification sent','congratulation','2026-12-16 12:05:38'),(14,2,5,'Notification sent','congratulation','2026-12-16 12:06:11'),(15,2,5,'Notification sent','congratulation','2026-12-16 12:08:29'),(16,2,0,'Customer login','','2026-12-16 13:26:18'),(17,2,0,'Customer login','','2026-12-16 15:52:25'),(18,13,0,'Customer login','','2026-12-16 18:16:08'),(19,13,0,'Customer login','','2026-12-16 18:24:18'),(20,14,0,'Customer login','','2026-12-17 11:18:35');
/*!40000 ALTER TABLE `bc_history` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `bc_login_events`
--

DROP TABLE IF EXISTS `bc_login_events`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bc_login_events` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `actor` varchar(10) NOT NULL,
  `identity_key` char(64) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `success` tinyint(4) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `actor` (`actor`,`identity_key`,`created_at`),
  KEY `user_id` (`user_id`,`created_at`)
) ENGINE=InnoDB AUTO_INCREMENT=30 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bc_login_events`
--

LOCK TABLES `bc_login_events` WRITE;
/*!40000 ALTER TABLE `bc_login_events` DISABLE KEYS */;
INSERT INTO `bc_login_events` VALUES (1,'customer','af9ea39ae34b1ed9d532723b415e12669763976129f7b4e20bf36a839240fb4d',NULL,0,'2026-12-01 04:42:07'),(2,'customer','fc500e42726fba077883408b821fd45aec1ff71db93b4e46df5c20b5700c622f',2,1,'2026-12-01 04:42:12'),(3,'admin','af9ea39ae34b1ed9d532723b415e12669763976129f7b4e20bf36a839240fb4d',NULL,0,'2026-12-01 04:46:44'),(4,'admin','af9ea39ae34b1ed9d532723b415e12669763976129f7b4e20bf36a839240fb4d',NULL,0,'2026-12-01 04:46:53'),(5,'admin','af9ea39ae34b1ed9d532723b415e12669763976129f7b4e20bf36a839240fb4d',NULL,0,'2026-12-01 04:46:59'),(6,'admin','af9ea39ae34b1ed9d532723b415e12669763976129f7b4e20bf36a839240fb4d',NULL,0,'2026-12-01 04:47:35'),(7,'admin','af9ea39ae34b1ed9d532723b415e12669763976129f7b4e20bf36a839240fb4d',NULL,0,'2026-12-01 04:50:18'),(8,'admin','af9ea39ae34b1ed9d532723b415e12669763976129f7b4e20bf36a839240fb4d',NULL,0,'2026-12-01 04:54:35'),(9,'admin','af9ea39ae34b1ed9d532723b415e12669763976129f7b4e20bf36a839240fb4d',NULL,0,'2026-12-01 04:58:45'),(10,'admin','af9ea39ae34b1ed9d532723b415e12669763976129f7b4e20bf36a839240fb4d',NULL,0,'2026-12-01 04:58:52'),(11,'customer','fc500e42726fba077883408b821fd45aec1ff71db93b4e46df5c20b5700c622f',2,1,'2026-12-01 05:00:51'),(12,'admin','af9ea39ae34b1ed9d532723b415e12669763976129f7b4e20bf36a839240fb4d',NULL,1,'2026-12-01 05:21:52'),(13,'customer','67073cb5a37d5c8df40c542308570607cd3c8eb7ebc3e31200ea3fc909ecea61',2,1,'2026-12-15 18:43:48'),(14,'customer','67073cb5a37d5c8df40c542308570607cd3c8eb7ebc3e31200ea3fc909ecea61',2,1,'2026-12-15 18:50:07'),(15,'customer','67073cb5a37d5c8df40c542308570607cd3c8eb7ebc3e31200ea3fc909ecea61',2,0,'2026-12-15 19:31:26'),(16,'customer','67073cb5a37d5c8df40c542308570607cd3c8eb7ebc3e31200ea3fc909ecea61',2,1,'2026-12-15 19:32:00'),(17,'customer','67073cb5a37d5c8df40c542308570607cd3c8eb7ebc3e31200ea3fc909ecea61',2,1,'2026-12-16 11:53:09'),(18,'customer','67073cb5a37d5c8df40c542308570607cd3c8eb7ebc3e31200ea3fc909ecea61',2,1,'2026-12-16 13:26:18'),(19,'customer','67073cb5a37d5c8df40c542308570607cd3c8eb7ebc3e31200ea3fc909ecea61',2,1,'2026-12-16 15:52:25'),(20,'customer','c64a16acd5140da3b8d6952244e3fc482ec69b3b6bfaeffff2810757ab8edf7e',NULL,0,'2026-12-16 18:14:32'),(21,'customer','a8ed964d5618b7f23e10f0c987b8fc9dafd7fae811c84c60dd1e98d07b39973b',13,1,'2026-12-16 18:16:08'),(22,'customer','9e381958159063ce639788b8d8677c830c48342712377c2667314eb4eed62f0e',NULL,0,'2026-12-16 18:23:49'),(23,'customer','a8ed964d5618b7f23e10f0c987b8fc9dafd7fae811c84c60dd1e98d07b39973b',13,1,'2026-12-16 18:24:18'),(24,'customer','8e585ee354aaaeb67788ecad932484ca8afb00736d1e64bb792b388faaebfd4c',1,0,'2026-12-17 11:16:42'),(25,'customer','5f7131eefde7b20df888b89056d16a28055c54cd73693e315ae1a4c9189b38ed',14,1,'2026-12-17 11:18:35');
/*!40000 ALTER TABLE `bc_login_events` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `bc_loyalty_points`
--

DROP TABLE IF EXISTS `bc_loyalty_points`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bc_loyalty_points` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `order_id` int(11) DEFAULT NULL,
  `points` int(11) NOT NULL,
  `type` enum('earn','redeem','bonus','expire','adjust') NOT NULL DEFAULT 'earn',
  `description` varchar(255) NOT NULL,
  `expires_at` date DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`,`created_at`),
  CONSTRAINT `fk_lp_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bc_loyalty_points`
--

LOCK TABLES `bc_loyalty_points` WRITE;
/*!40000 ALTER TABLE `bc_loyalty_points` DISABLE KEYS */;
INSERT INTO `bc_loyalty_points` VALUES (1,2,25,22,'earn','Earned on Order #BC-20261216-8210B7','2027-12-16','2026-12-16 13:27:58'),(2,2,25,-22,'adjust','Order cancelled','2027-12-16','2026-12-16 13:28:24');
/*!40000 ALTER TABLE `bc_loyalty_points` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `bc_loyalty_tiers`
--

DROP TABLE IF EXISTS `bc_loyalty_tiers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bc_loyalty_tiers` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(40) NOT NULL,
  `min_points` int(11) NOT NULL DEFAULT 0,
  `points_per_100` int(11) NOT NULL DEFAULT 5,
  `birthday_bonus` int(11) NOT NULL DEFAULT 50,
  `perks_text` varchar(255) NOT NULL,
  `badge_color` varchar(30) NOT NULL DEFAULT '#B96B32',
  `sort_order` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bc_loyalty_tiers`
--

LOCK TABLES `bc_loyalty_tiers` WRITE;
/*!40000 ALTER TABLE `bc_loyalty_tiers` DISABLE KEYS */;
INSERT INTO `bc_loyalty_tiers` VALUES (1,'Bronze',0,5,50,'Earn 5 points per ₹100 spent & early access to seasonal batches.','#B96B32',1),(2,'Silver',500,7,100,'Earn 7 points per ₹100 + priority oven-fresh dispatch.','#8D99AE',2),(3,'Gold',1500,10,200,'Earn 10 points per ₹100 + birthday gift box eligibility.','#F4B942',3),(4,'Platinum',3500,12,350,'Earn 12 points per ₹100 + complimentary gift wrapping on request.','#6C757D',4),(5,'Diamond',7000,15,500,'Earn 15 points per ₹100 + concierge support & exclusive tasting tins.','#321B14',5);
/*!40000 ALTER TABLE `bc_loyalty_tiers` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `bc_messages`
--

DROP TABLE IF EXISTS `bc_messages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bc_messages` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `subject` varchar(120) NOT NULL,
  `body` varchar(1500) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`,`id`),
  CONSTRAINT `bc_messages_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bc_messages`
--

LOCK TABLES `bc_messages` WRITE;
/*!40000 ALTER TABLE `bc_messages` DISABLE KEYS */;
/*!40000 ALTER TABLE `bc_messages` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `bc_newsletter`
--

DROP TABLE IF EXISTS `bc_newsletter`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bc_newsletter` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `email` varchar(150) NOT NULL,
  `status` enum('subscribed','unsubscribed') DEFAULT 'subscribed',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bc_newsletter`
--

LOCK TABLES `bc_newsletter` WRITE;
/*!40000 ALTER TABLE `bc_newsletter` DISABLE KEYS */;
/*!40000 ALTER TABLE `bc_newsletter` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `bc_notifications`
--

DROP TABLE IF EXISTS `bc_notifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bc_notifications` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `title` varchar(120) NOT NULL,
  `body` varchar(400) NOT NULL,
  `link` varchar(200) DEFAULT 'account.php',
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`,`is_read`),
  CONSTRAINT `fk_notif_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=25 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bc_notifications`
--

LOCK TABLES `bc_notifications` WRITE;
/*!40000 ALTER TABLE `bc_notifications` DISABLE KEYS */;
INSERT INTO `bc_notifications` VALUES (1,2,'congratulation','wow','account.php?tab=notifications',1,'2026-12-16 12:05:38'),(2,2,'congratulation','wow','account.php?tab=notifications',1,'2026-12-16 12:06:11'),(3,2,'congratulation','wow','account.php?tab=notifications',1,'2026-12-16 12:08:29'),(4,2,'Order BC-20261013-6250E1 Updated','Your order status is now: Processing.','orders.php?ord=BC-20261013-6250E1',1,'2026-12-16 12:51:51'),(5,2,'Order BC-20261129-201893 Updated','Your order status is now: Shipped.','orders.php?ord=BC-20261129-201893',1,'2026-12-16 12:51:59'),(6,2,'Order BC-20261129-201893 Updated','Your order status is now: Delivered.','orders.php?ord=BC-20261129-201893',1,'2026-12-16 12:52:02'),(7,2,'Order BC-20261013-A2B73C Updated','Your order status is now: Shipped.','orders.php?ord=BC-20261013-A2B73C',1,'2026-12-16 12:52:06'),(8,2,'Order BC-20261013-A2B73C Updated','Your order status is now: Delivered.','orders.php?ord=BC-20261013-A2B73C',1,'2026-12-16 12:52:10'),(9,2,'Order BC-20261013-21BE24 Updated','Your order status is now: Delivered.','orders.php?ord=BC-20261013-21BE24',1,'2026-12-16 13:26:57'),(10,2,'Order Placed!','Order #BC-20261216-8210B7 for ₹499.00 has been received.','orders.php?ord=BC-20261216-8210B7',1,'2026-12-16 13:27:58'),(11,2,'Order Cancelled','Order #BC-20261216-8210B7 was cancelled.','orders.php?ord=BC-20261216-8210B7',1,'2026-12-16 13:28:24'),(12,2,'Request Update · BC-20261013-A2B73C','Your return/issue request is now marked: Approved.','account.php?tab=returns',1,'2026-12-16 13:30:43'),(13,2,'Order Placed!','Order #BC-20261216-5F5E71 for ₹1.00 has been received.','orders.php?ord=BC-20261216-5F5E71',1,'2026-12-16 14:02:49'),(14,2,'UPI payment confirmed','BC-20261216-5F5E71 · ₹1.00 received.','orders.php?ord=BC-20261216-5F5E71',1,'2026-12-16 14:05:51'),(15,2,'Order Placed!','Order #BC-20261216-519D8A for ₹1.00 has been received.','orders.php?ord=BC-20261216-519D8A',1,'2026-12-16 16:02:25'),(16,2,'UPI payment confirmed','BC-20261216-519D8A · ₹1.00 received.','orders.php?ord=BC-20261216-519D8A',1,'2026-12-16 16:04:41'),(17,12,'Welcome to ButterCrunch!','Your bakery account is ready. Explore freshly baked butter biscuits & active coupons.','products.php',0,'2026-12-16 18:14:55'),(18,13,'Welcome to ButterCrunch!','Your bakery account is ready. Explore freshly baked butter biscuits & active coupons.','products.php',0,'2026-12-16 18:15:48'),(19,14,'Welcome to ButterCrunch!','Your bakery account is ready. Explore freshly baked butter biscuits & active coupons.','products.php',0,'2026-12-17 11:18:15');
/*!40000 ALTER TABLE `bc_notifications` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `bc_operations`
--

DROP TABLE IF EXISTS `bc_operations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bc_operations` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `actor` int(11) NOT NULL,
  `kind` varchar(30) NOT NULL,
  `ref_id` int(11) NOT NULL,
  `detail` varchar(500) NOT NULL,
  `units` int(11) NOT NULL DEFAULT 0,
  `amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `batch` varchar(50) DEFAULT NULL,
  `expires` date DEFAULT NULL,
  `recorded` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `kind` (`kind`,`recorded`),
  KEY `expires` (`expires`),
  KEY `ix_bc_recorded` (`recorded`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bc_operations`
--

LOCK TABLES `bc_operations` WRITE;
/*!40000 ALTER TABLE `bc_operations` DISABLE KEYS */;
INSERT INTO `bc_operations` VALUES (1,5,'Order',21,'Pending → Processing',0,0.00,NULL,NULL,'2026-12-16 18:21:51'),(2,5,'Order',23,'Processing → Shipped',0,0.00,NULL,NULL,'2026-12-16 18:21:59'),(3,5,'Order',23,'Shipped → Delivered',0,0.00,NULL,NULL,'2026-12-16 18:22:02'),(4,5,'Order',22,'Processing → Shipped',0,0.00,NULL,NULL,'2026-12-16 18:22:06'),(5,5,'Order',22,'Shipped → Delivered',0,0.00,NULL,NULL,'2026-12-16 18:22:10'),(6,5,'Order',18,'Shipped → Delivered',0,0.00,NULL,NULL,'2026-12-16 18:56:57');
/*!40000 ALTER TABLE `bc_operations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `bc_order_events`
--

DROP TABLE IF EXISTS `bc_order_events`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bc_order_events` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL,
  `status` varchar(32) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `note` varchar(255) DEFAULT NULL,
  `actor_type` varchar(20) DEFAULT 'system',
  PRIMARY KEY (`id`),
  KEY `order_id` (`order_id`,`id`),
  KEY `ix_bc_created_at` (`created_at`),
  CONSTRAINT `bc_order_events_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=34 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bc_order_events`
--

LOCK TABLES `bc_order_events` WRITE;
/*!40000 ALTER TABLE `bc_order_events` DISABLE KEYS */;
INSERT INTO `bc_order_events` VALUES (1,14,'Order Placed','2026-09-12 03:31:13','Order received by ButterCrunch Bakery','system'),(2,15,'Order Placed','2026-10-13 04:05:43','Order received by ButterCrunch Bakery','system'),(3,16,'Order Placed','2026-10-13 04:07:22','Order received by ButterCrunch Bakery','system'),(4,21,'Order Placed','2026-10-13 07:48:27','Order received by ButterCrunch Bakery','system'),(5,13,'Order Placed','2026-09-12 03:29:39','Order received by ButterCrunch Bakery','system'),(6,13,'Processing','2026-09-12 03:29:39','Recorded status: Processing','system'),(7,17,'Order Placed','2026-10-13 05:23:20','Order received by ButterCrunch Bakery','system'),(8,17,'Processing','2026-10-13 05:23:20','Recorded status: Processing','system'),(9,19,'Order Placed','2026-10-13 06:03:44','Order received by ButterCrunch Bakery','system'),(10,19,'Processing','2026-10-13 06:03:44','Recorded status: Processing','system'),(11,22,'Order Placed','2026-10-13 07:57:41','Order received by ButterCrunch Bakery','system'),(12,22,'Processing','2026-10-13 07:57:41','Recorded status: Processing','system'),(13,23,'Order Placed','2026-11-29 16:27:24','Order received by ButterCrunch Bakery','system'),(14,23,'Processing','2026-11-29 16:27:24','Recorded status: Processing','system'),(15,18,'Order Placed','2026-10-13 05:25:01','Order received by ButterCrunch Bakery','system'),(16,18,'Shipped','2026-10-13 05:25:01','Recorded status: Shipped','system'),(17,11,'Order Placed','2026-09-11 15:24:04','Order received by ButterCrunch Bakery','system'),(18,11,'Delivered','2026-09-11 15:24:04','Recorded status: Delivered','system'),(19,24,'Order Placed','2026-11-30 01:43:21','Order received by ButterCrunch Bakery','system'),(20,24,'Delivered','2026-11-30 01:43:21','Recorded status: Delivered','system'),(21,10,'Order Placed','2026-09-10 16:01:04','Order received by ButterCrunch Bakery','system'),(22,10,'Cancelled','2026-09-10 16:01:04','Recorded status: Cancelled','system'),(23,21,'Processing','2026-12-16 12:51:51','Updated by bakery admin','admin'),(24,23,'Shipped','2026-12-16 12:51:59','Updated by bakery admin','admin'),(25,23,'Delivered','2026-12-16 12:52:02','Updated by bakery admin','admin'),(26,22,'Shipped','2026-12-16 12:52:06','Updated by bakery admin','admin'),(27,22,'Delivered','2026-12-16 12:52:10','Updated by bakery admin','admin'),(28,18,'Delivered','2026-12-16 13:26:57','Updated by bakery admin','admin'),(29,25,'Order Placed','2026-12-16 13:27:57','Order placed via COD (Standard delivery)','customer'),(30,25,'Cancelled','2026-12-16 13:28:24','n','customer'),(31,26,'Order Placed','2026-12-16 14:02:49','Order placed via UPI (Standard delivery)','customer'),(32,27,'Order Placed','2026-12-16 16:02:25','Order placed via UPI (Standard delivery)','customer');
/*!40000 ALTER TABLE `bc_order_events` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `bc_order_requests`
--

DROP TABLE IF EXISTS `bc_order_requests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bc_order_requests` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `request_type` enum('cancel','return','replacement','missing_item','damaged_item') NOT NULL,
  `reason` varchar(255) NOT NULL,
  `details` text DEFAULT NULL,
  `photo` varchar(255) DEFAULT NULL,
  `status` enum('Pending','Approved','Rejected','Completed','Refunded') DEFAULT 'Pending',
  `refund_amount` decimal(10,2) DEFAULT 0.00,
  `admin_note` varchar(500) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `order_id` (`order_id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `fk_or_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_or_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bc_order_requests`
--

LOCK TABLES `bc_order_requests` WRITE;
/*!40000 ALTER TABLE `bc_order_requests` DISABLE KEYS */;
INSERT INTO `bc_order_requests` VALUES (1,22,2,'replacement','broken','d',NULL,'Approved',1.00,'','2026-12-16 13:04:17','2026-12-16 13:30:43');
/*!40000 ALTER TABLE `bc_order_requests` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `bc_password_resets`
--

DROP TABLE IF EXISTS `bc_password_resets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bc_password_resets` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `token_hash` char(64) NOT NULL,
  `expires_at` datetime NOT NULL,
  `used_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `token_hash` (`token_hash`),
  KEY `fk_pr_user` (`user_id`),
  CONSTRAINT `fk_pr_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bc_password_resets`
--

LOCK TABLES `bc_password_resets` WRITE;
/*!40000 ALTER TABLE `bc_password_resets` DISABLE KEYS */;
/*!40000 ALTER TABLE `bc_password_resets` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `bc_payment_events`
--

DROP TABLE IF EXISTS `bc_payment_events`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bc_payment_events` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL,
  `kind` enum('Collection','Refund','Settlement') NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `receipt` varchar(80) NOT NULL,
  `memo` varchar(255) NOT NULL,
  `actor` int(11) NOT NULL,
  `request_id` bigint(20) DEFAULT NULL,
  `token` char(32) NOT NULL,
  `recorded_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `token` (`token`),
  UNIQUE KEY `unique_receipt` (`kind`,`receipt`),
  UNIQUE KEY `one_refund_per_request` (`request_id`),
  KEY `by_order` (`order_id`,`kind`),
  KEY `by_time` (`recorded_at`),
  CONSTRAINT `bc_payment_events_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`amount` > 0)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bc_payment_events`
--

LOCK TABLES `bc_payment_events` WRITE;
/*!40000 ALTER TABLE `bc_payment_events` DISABLE KEYS */;
INSERT INTO `bc_payment_events` VALUES (1,26,'Collection',1.00,'UPI-984269285720','UPI · bank statement verified',5,NULL,'c218543a5a49ba4674621ad4e382dc90','2026-12-16 19:35:51'),(2,27,'Collection',1.00,'UPI-290200046031','UPI · bank statement verified',5,NULL,'bb138e79718198227b298e1ce20c7b04','2026-12-16 21:34:41');
/*!40000 ALTER TABLE `bc_payment_events` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `bc_people`
--

DROP TABLE IF EXISTS `bc_people`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bc_people` (
  `user_id` int(11) NOT NULL,
  `state` varchar(16) NOT NULL DEFAULT 'active',
  `until_at` datetime DEFAULT NULL,
  `archived` datetime DEFAULT NULL,
  `verified` int(11) NOT NULL DEFAULT 0,
  `vip` int(11) NOT NULL DEFAULT 0,
  `revision` int(11) NOT NULL DEFAULT 0,
  `city` varchar(80) DEFAULT '',
  `pin` varchar(6) DEFAULT '',
  `last_login` datetime DEFAULT NULL,
  `seen` datetime DEFAULT NULL,
  PRIMARY KEY (`user_id`),
  KEY `archived` (`archived`,`state`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bc_people`
--

LOCK TABLES `bc_people` WRITE;
/*!40000 ALTER TABLE `bc_people` DISABLE KEYS */;
INSERT INTO `bc_people` VALUES (2,'active',NULL,NULL,0,1,3,'','','2026-12-16 15:52:25','2026-12-16 20:04:14'),(6,'active',NULL,NULL,0,0,1,'','',NULL,NULL),(12,'active',NULL,NULL,0,0,0,'','',NULL,NULL),(13,'active',NULL,NULL,0,0,0,'','','2026-12-16 18:24:18','2026-12-16 18:24:18'),(14,'active',NULL,NULL,0,0,0,'','','2026-12-17 11:18:35','2026-12-17 11:32:13');
/*!40000 ALTER TABLE `bc_people` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `bc_pincodes`
--

DROP TABLE IF EXISTS `bc_pincodes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bc_pincodes` (
  `pincode` varchar(6) NOT NULL,
  `city` varchar(80) NOT NULL,
  `state` varchar(80) NOT NULL,
  `delivery_days` int(11) NOT NULL DEFAULT 3,
  `express_available` tinyint(1) NOT NULL DEFAULT 0,
  `cod_available` tinyint(1) NOT NULL DEFAULT 1,
  `is_serviceable` tinyint(1) NOT NULL DEFAULT 1,
  `standard_fee` decimal(10,2) DEFAULT NULL,
  `express_fee` decimal(10,2) DEFAULT NULL,
  `min_order` decimal(10,2) DEFAULT NULL,
  `cod_limit` decimal(10,2) DEFAULT NULL,
  PRIMARY KEY (`pincode`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bc_pincodes`
--

LOCK TABLES `bc_pincodes` WRITE;
/*!40000 ALTER TABLE `bc_pincodes` DISABLE KEYS */;
INSERT INTO `bc_pincodes` VALUES ('110001','New Delhi','Delhi',3,1,1,1,NULL,NULL,NULL,NULL),('302001','Jaipur','Rajasthan',3,0,1,1,NULL,NULL,NULL,NULL),('380001','Ahmedabad','Gujarat',2,1,1,1,NULL,NULL,NULL,NULL),('390001','Vadodara','Gujarat',2,1,1,1,NULL,NULL,NULL,NULL),('394190','Surat','Gujarat',1,1,1,1,NULL,NULL,NULL,NULL),('395001','Surat','Gujarat',1,1,1,1,NULL,NULL,NULL,NULL),('395007','Surat','Gujarat',1,1,1,1,NULL,NULL,NULL,NULL),('400001','Mumbai','Maharashtra',2,1,1,1,NULL,NULL,NULL,NULL),('411001','Pune','Maharashtra',2,1,1,1,NULL,NULL,NULL,NULL),('500001','Hyderabad','Telangana',3,1,1,1,NULL,NULL,NULL,NULL),('560001','Bengaluru','Karnataka',3,1,1,1,NULL,NULL,NULL,NULL),('600001','Chennai','Tamil Nadu',4,0,1,1,NULL,NULL,NULL,NULL),('700001','Kolkata','West Bengal',4,0,1,1,NULL,NULL,NULL,NULL);
/*!40000 ALTER TABLE `bc_pincodes` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `bc_product_qa`
--

DROP TABLE IF EXISTS `bc_product_qa`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bc_product_qa` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `product_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `question` text NOT NULL,
  `answer` text DEFAULT NULL,
  `answered_by` int(11) DEFAULT NULL,
  `answered_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `product_id` (`product_id`),
  KEY `fk_qa_user` (`user_id`),
  CONSTRAINT `fk_qa_prod` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_qa_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bc_product_qa`
--

LOCK TABLES `bc_product_qa` WRITE;
/*!40000 ALTER TABLE `bc_product_qa` DISABLE KEYS */;
/*!40000 ALTER TABLE `bc_product_qa` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `bc_recently_viewed`
--

DROP TABLE IF EXISTS `bc_recently_viewed`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bc_recently_viewed` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `session_id` varchar(128) NOT NULL,
  `product_id` int(11) NOT NULL,
  `viewed_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`,`viewed_at`),
  KEY `session_id` (`session_id`,`viewed_at`),
  KEY `fk_rv_prod` (`product_id`),
  CONSTRAINT `fk_rv_prod` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=18 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bc_recently_viewed`
--

LOCK TABLES `bc_recently_viewed` WRITE;
/*!40000 ALTER TABLE `bc_recently_viewed` DISABLE KEYS */;
INSERT INTO `bc_recently_viewed` VALUES (1,NULL,'tdd7eg7afcsjasddgs9e69feef',15,'2026-12-15 18:18:51'),(2,NULL,'hifv3eedb3r7aelse73pltaqvo',11,'2026-12-15 18:20:34'),(3,NULL,'l6vcu7ono8l101ttnjnlskrdg5',11,'2026-12-15 18:20:44'),(5,NULL,'5rlhsk3t4gqm3qe7r6hmne2jcg',14,'2026-12-15 19:33:47'),(6,NULL,'n1q64fa6hgulkt7his0p1li23g',11,'2026-12-16 11:57:35'),(7,NULL,'ia8r5hbfel2bgmvdlfoce577vq',11,'2026-12-16 11:58:23'),(8,NULL,'4o40a4is12bkoo5h8rr6jg35ml',11,'2026-12-16 12:03:15'),(9,NULL,'rljqns4d49rikq00mm2r2hk39r',11,'2026-12-16 12:04:29'),(10,NULL,'9hhjo4ntb1obm5ucncnglf55s2',11,'2026-12-16 12:39:54'),(12,2,'0c2i957m3biokhh1b2guga36de',26,'2026-12-16 16:02:07'),(15,14,'ti5v5h6mv5gnekblrgqvta7md3',26,'2026-12-17 11:32:16'),(16,NULL,'oa1veuem2chhf8n6oma7rp2ig2',11,'2026-12-28 02:33:19'),(17,NULL,'nsbq1jdusi83n22ovhgkn265lp',11,'2026-12-28 02:37:41');
/*!40000 ALTER TABLE `bc_recently_viewed` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `bc_review_reports`
--

DROP TABLE IF EXISTS `bc_review_reports`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bc_review_reports` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `review_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `reason` varchar(255) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_rr` (`review_id`,`user_id`),
  KEY `fk_rr_user` (`user_id`),
  CONSTRAINT `fk_rr_review` FOREIGN KEY (`review_id`) REFERENCES `reviews` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rr_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bc_review_reports`
--

LOCK TABLES `bc_review_reports` WRITE;
/*!40000 ALTER TABLE `bc_review_reports` DISABLE KEYS */;
/*!40000 ALTER TABLE `bc_review_reports` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `bc_review_votes`
--

DROP TABLE IF EXISTS `bc_review_votes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bc_review_votes` (
  `review_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`review_id`,`user_id`),
  KEY `fk_rv_user` (`user_id`),
  CONSTRAINT `fk_rv_review` FOREIGN KEY (`review_id`) REFERENCES `reviews` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rv_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bc_review_votes`
--

LOCK TABLES `bc_review_votes` WRITE;
/*!40000 ALTER TABLE `bc_review_votes` DISABLE KEYS */;
/*!40000 ALTER TABLE `bc_review_votes` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `bc_saved_for_later`
--

DROP TABLE IF EXISTS `bc_saved_for_later`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bc_saved_for_later` (
  `user_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `variant_id` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`user_id`,`product_id`,`variant_id`),
  KEY `fk_sfl_prod` (`product_id`),
  CONSTRAINT `fk_sfl_prod` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_sfl_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bc_saved_for_later`
--

LOCK TABLES `bc_saved_for_later` WRITE;
/*!40000 ALTER TABLE `bc_saved_for_later` DISABLE KEYS */;
/*!40000 ALTER TABLE `bc_saved_for_later` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `bc_search_logs`
--

DROP TABLE IF EXISTS `bc_search_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bc_search_logs` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `query` varchar(120) NOT NULL,
  `results_count` int(11) NOT NULL DEFAULT 0,
  `user_id` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `query` (`query`),
  KEY `created_at` (`created_at`)
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bc_search_logs`
--

LOCK TABLES `bc_search_logs` WRITE;
/*!40000 ALTER TABLE `bc_search_logs` DISABLE KEYS */;
INSERT INTO `bc_search_logs` VALUES (1,'chocolate',6,NULL,'2026-12-15 18:20:34'),(2,'chocolaty butter cookies',0,14,'2026-12-17 11:25:29'),(3,'premium cookies',4,14,'2026-12-17 11:25:43'),(4,'chocolate',4,NULL,'2026-12-28 02:33:20'),(5,'chocolate',4,NULL,'2026-12-28 02:34:51'),(6,'chocolate',4,NULL,'2026-12-28 02:35:21'),(7,'chocolate',4,NULL,'2026-12-28 02:36:02'),(8,'chocolate',4,NULL,'2026-12-28 02:37:00');
/*!40000 ALTER TABLE `bc_search_logs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `bc_store_settings`
--

DROP TABLE IF EXISTS `bc_store_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bc_store_settings` (
  `setting_key` varchar(80) NOT NULL,
  `setting_value` text DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bc_store_settings`
--

LOCK TABLES `bc_store_settings` WRITE;
/*!40000 ALTER TABLE `bc_store_settings` DISABLE KEYS */;
INSERT INTO `bc_store_settings` VALUES ('announcement_text','Free fresh delivery across India on orders ₹499+ · Baked in small batches with 100% creamery butter','2026-12-15 18:11:18'),('bakery_address','Amrutkunj & Opera Place Society, Surat, Gujarat 394190','2026-12-15 18:11:18'),('bakery_email','support@buttercrunch.com','2026-12-15 18:11:18'),('bakery_fssai','','2026-12-15 18:11:18'),('bakery_phone','+91 9725358466','2026-12-15 18:11:18'),('bakery_whatsapp','919725358466','2026-12-15 18:11:18'),('express_shipping_enabled','1','2026-12-15 18:11:18'),('express_shipping_fee','99','2026-12-15 18:11:18'),('flash_sale_enabled','0','2026-12-15 18:11:18'),('flash_sale_end','','2026-12-15 18:11:18'),('flash_sale_title','Golden Oven Flash Offer','2026-12-15 18:11:18'),('free_delivery_threshold','499','2026-12-15 18:11:18'),('gift_wrap_fee','35','2026-12-15 18:11:18'),('monetary_rewards_enabled','0','2026-12-15 18:11:18'),('payment_gateway_enabled','0','2026-12-15 18:11:18'),('payment_gateway_key_id','','2026-12-15 18:11:18'),('payment_gateway_provider','razorpay','2026-12-15 18:11:18'),('points_per_100_inr','5','2026-12-15 18:11:18'),('section_visibility','{\"hero\":1,\"categories\":1,\"flavours\":1,\"budget\":1,\"bestsellers\":1,\"trending\":1,\"new_arrivals\":1,\"featured\":1,\"offers\":1,\"combos\":1,\"family_packs\":1,\"gift_hampers\":1,\"sugar_free\":1,\"recently_viewed\":1,\"recommended\":1,\"reviews\":1,\"story\":1,\"ingredients\":1,\"faq\":1,\"newsletter\":1}','2026-12-15 18:11:18'),('standard_shipping_fee','0','2026-12-16 14:02:33');
/*!40000 ALTER TABLE `bc_store_settings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `bc_ticket_messages`
--

DROP TABLE IF EXISTS `bc_ticket_messages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bc_ticket_messages` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `ticket_id` int(11) NOT NULL,
  `admin_id` int(11) DEFAULT NULL,
  `body` varchar(1500) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `ticket_id` (`ticket_id`,`id`),
  CONSTRAINT `bc_ticket_messages_ibfk_1` FOREIGN KEY (`ticket_id`) REFERENCES `bc_tickets` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bc_ticket_messages`
--

LOCK TABLES `bc_ticket_messages` WRITE;
/*!40000 ALTER TABLE `bc_ticket_messages` DISABLE KEYS */;
/*!40000 ALTER TABLE `bc_ticket_messages` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `bc_tickets`
--

DROP TABLE IF EXISTS `bc_tickets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bc_tickets` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `category` varchar(32) NOT NULL,
  `subject` varchar(120) NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'Open',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `ticket_number` varchar(32) DEFAULT NULL,
  `order_id` int(11) DEFAULT NULL,
  `attachment` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`,`id`),
  KEY `status` (`status`,`updated_at`),
  KEY `ix_bc_updated_at` (`updated_at`),
  CONSTRAINT `bc_tickets_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bc_tickets`
--

LOCK TABLES `bc_tickets` WRITE;
/*!40000 ALTER TABLE `bc_tickets` DISABLE KEYS */;
/*!40000 ALTER TABLE `bc_tickets` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `bc_upi_audit`
--

DROP TABLE IF EXISTS `bc_upi_audit`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bc_upi_audit` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `actor` int(11) NOT NULL,
  `order_id` int(11) DEFAULT NULL,
  `action_name` varchar(40) NOT NULL,
  `detail` varchar(512) NOT NULL,
  `recorded_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_bcupi_actor` (`actor`,`action_name`,`recorded_at`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bc_upi_audit`
--

LOCK TABLES `bc_upi_audit` WRITE;
/*!40000 ALTER TABLE `bc_upi_audit` DISABLE KEYS */;
INSERT INTO `bc_upi_audit` VALUES (1,5,NULL,'Settings changed','off | ButterCrunch |  | COD 1 → manual | ButterCrunch | 9725358466@fam | COD 0','2026-12-16 19:29:27'),(2,0,26,'Submitted','Customer submitted UTR ending 5720','2026-12-16 19:35:00'),(3,5,26,'Payment verified','984269285720','2026-12-16 19:35:51'),(4,0,27,'Submitted','Customer submitted UTR ending 6031','2026-12-16 21:34:01'),(5,5,27,'Payment verified','290200046031','2026-12-16 21:34:41');
/*!40000 ALTER TABLE `bc_upi_audit` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `bc_upi_claims`
--

DROP TABLE IF EXISTS `bc_upi_claims`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bc_upi_claims` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL,
  `utr` varchar(32) NOT NULL,
  `evidence` mediumblob DEFAULT NULL,
  `state` varchar(16) NOT NULL DEFAULT 'Review',
  `reason` varchar(200) NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `reviewed_by` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_bcupi_claim` (`order_id`,`state`),
  KEY `idx_bcupi_utr` (`utr`),
  CONSTRAINT `bc_upi_claims_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `bc_upi_intents` (`order_id`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bc_upi_claims`
--

LOCK TABLES `bc_upi_claims` WRITE;
/*!40000 ALTER TABLE `bc_upi_claims` DISABLE KEYS */;
INSERT INTO `bc_upi_claims` VALUES (1,26,'984269285720',NULL,'Approved','','2026-12-16 19:35:00','2026-12-16 19:35:51',5),(2,27,'290200046031',NULL,'Approved','','2026-12-16 21:34:01','2026-12-16 21:34:41',5);
/*!40000 ALTER TABLE `bc_upi_claims` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `bc_upi_config`
--

DROP TABLE IF EXISTS `bc_upi_config`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bc_upi_config` (
  `id` int(11) NOT NULL,
  `revision` int(11) NOT NULL DEFAULT 1,
  `channel` varchar(12) NOT NULL DEFAULT 'off',
  `cod_enabled` tinyint(4) NOT NULL DEFAULT 1,
  `merchant` varchar(60) NOT NULL DEFAULT 'ButterCrunch',
  `vpa` varchar(100) NOT NULL DEFAULT '',
  `edited_by` int(11) DEFAULT NULL,
  `edited_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bc_upi_config`
--

LOCK TABLES `bc_upi_config` WRITE;
/*!40000 ALTER TABLE `bc_upi_config` DISABLE KEYS */;
INSERT INTO `bc_upi_config` VALUES (1,2,'manual',0,'ButterCrunch','9725358466@fam',5,'2026-12-16 19:29:27');
/*!40000 ALTER TABLE `bc_upi_config` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `bc_upi_intents`
--

DROP TABLE IF EXISTS `bc_upi_intents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bc_upi_intents` (
  `order_id` int(11) NOT NULL,
  `ref` varchar(32) NOT NULL,
  `channel` varchar(12) NOT NULL,
  `merchant` varchar(60) NOT NULL,
  `vpa` varchar(100) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `revision` int(11) NOT NULL,
  `merchant_key` char(64) DEFAULT NULL,
  `qr_id` varchar(80) DEFAULT NULL,
  `qr_url` varchar(255) DEFAULT NULL,
  `close_at` bigint(20) DEFAULT NULL,
  `last_checked` bigint(20) NOT NULL DEFAULT 0,
  `started` bigint(20) NOT NULL DEFAULT 0,
  `state` varchar(20) NOT NULL DEFAULT 'Awaiting',
  `received_ref` varchar(80) DEFAULT NULL,
  `updated_at` datetime NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`order_id`),
  UNIQUE KEY `ref` (`ref`),
  UNIQUE KEY `qr_id` (`qr_id`),
  UNIQUE KEY `received_ref` (`received_ref`),
  KEY `idx_bcupi_state` (`state`,`updated_at`),
  CONSTRAINT `bc_upi_intents_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bc_upi_intents`
--

LOCK TABLES `bc_upi_intents` WRITE;
/*!40000 ALTER TABLE `bc_upi_intents` DISABLE KEYS */;
INSERT INTO `bc_upi_intents` VALUES (26,'BCD031BFF52586BD093367','manual','ButterCrunch','9725358466@fam',1.00,2,NULL,NULL,NULL,NULL,0,0,'Paid','984269285720','2026-12-16 19:35:51','2026-12-16 19:32:49'),(27,'BC58506269B2F7D84E9AB1','manual','ButterCrunch','9725358466@fam',1.00,2,NULL,NULL,NULL,NULL,0,0,'Paid','290200046031','2026-12-16 21:34:41','2026-12-16 21:32:25');
/*!40000 ALTER TABLE `bc_upi_intents` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `bc_user_preferences`
--

DROP TABLE IF EXISTS `bc_user_preferences`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bc_user_preferences` (
  `user_id` int(11) NOT NULL,
  `birthday` date DEFAULT NULL,
  `referral_code` varchar(32) DEFAULT NULL,
  `referred_by` int(11) DEFAULT NULL,
  `notif_orders` tinyint(1) NOT NULL DEFAULT 1,
  `notif_offers` tinyint(1) NOT NULL DEFAULT 1,
  `notif_newsletter` tinyint(1) NOT NULL DEFAULT 1,
  `privacy_show_reviews` tinyint(1) NOT NULL DEFAULT 1,
  `privacy_personalized` tinyint(1) NOT NULL DEFAULT 1,
  `language` varchar(10) NOT NULL DEFAULT 'en',
  `deactivated_at` datetime DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `referral_code` (`referral_code`),
  CONSTRAINT `fk_up_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bc_user_preferences`
--

LOCK TABLES `bc_user_preferences` WRITE;
/*!40000 ALTER TABLE `bc_user_preferences` DISABLE KEYS */;
INSERT INTO `bc_user_preferences` VALUES (1,NULL,'VARU001A82',NULL,1,1,1,1,1,'en',NULL,'2026-12-15 18:11:18'),(2,NULL,'VARU0022B5',NULL,1,1,1,1,1,'en',NULL,'2026-12-16 12:03:26'),(5,NULL,'PRIN005883',NULL,1,1,1,1,1,'en',NULL,'2026-12-15 18:11:18'),(6,NULL,'MEET006ACA',NULL,1,1,1,1,1,'en',NULL,'2026-12-15 18:11:18'),(7,NULL,'YASH007C1E',NULL,1,1,1,1,1,'en',NULL,'2026-12-15 18:11:18'),(8,NULL,'MEET00829B',NULL,1,1,1,1,1,'en',NULL,'2026-12-15 18:11:18'),(12,NULL,'VARU012779',NULL,1,1,1,1,1,'en',NULL,'2026-12-16 18:14:55'),(13,NULL,'VARU013F4B',NULL,1,1,1,1,1,'en',NULL,'2026-12-16 18:15:48'),(14,NULL,'VARU014476',NULL,1,1,1,1,1,'en',NULL,'2026-12-17 11:24:54');
/*!40000 ALTER TABLE `bc_user_preferences` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `bc_user_sessions`
--

DROP TABLE IF EXISTS `bc_user_sessions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bc_user_sessions` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `session_id` varchar(128) NOT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `ip_address` varchar(64) DEFAULT NULL,
  `last_active` datetime NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_us_sess` (`user_id`,`session_id`),
  CONSTRAINT `fk_us_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=1012 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bc_user_sessions`
--

LOCK TABLES `bc_user_sessions` WRITE;
/*!40000 ALTER TABLE `bc_user_sessions` DISABLE KEYS */;
INSERT INTO `bc_user_sessions` VALUES (1,2,'1reikk5eu8hc3bapo8fbpkm59m','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/159.0.0.0 Safari/537.36 Edg/159.0.0.0','::1','2026-12-16 00:15:44','2026-12-15 18:43:48'),(15,2,'ks6qip34s92lq8h70jc9hqq88u','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/159.0.0.0 Safari/537.36 Edg/159.0.0.0','::1','2026-12-16 00:19:55','2026-12-15 18:45:44'),(28,2,'8lsbic050l9ltlhg73924bcsh1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/159.0.0.0 Safari/537.36 Edg/159.0.0.0','::1','2026-12-16 01:01:18','2026-12-15 18:50:07'),(58,2,'ojuila61blsqv8aiafkg0r9vbo','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/159.0.0.0 Safari/537.36 Edg/159.0.0.0','::1','2026-12-16 01:02:30','2026-12-15 19:32:00'),(62,2,'ibu05tmsfvqqkifb67nrsc9f09','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/159.0.0.0 Safari/537.36 Edg/159.0.0.0','::1','2026-12-16 18:20:36','2026-12-16 11:53:09'),(129,2,'jd4255cq7p759m05uuqd4cmng9','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/159.0.0.0 Safari/537.36 Edg/159.0.0.0','::1','2026-12-16 18:36:20','2026-12-16 12:50:37'),(193,2,'44rjhl55fe2pm1iou1j5h8mpua','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/159.0.0.0 Safari/537.36 Edg/159.0.0.0','::1','2026-12-16 18:56:35','2026-12-16 13:26:18'),(197,2,'vaqq1d03rn4p1jc2jnr4nkrfkd','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/159.0.0.0 Safari/537.36 Edg/159.0.0.0','::1','2026-12-16 19:48:25','2026-12-16 13:26:35'),(353,2,'0c2i957m3biokhh1b2guga36de','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/159.0.0.0 Safari/537.36 Edg/159.0.0.0','::1','2026-12-17 01:34:31','2026-12-16 15:52:25'),(392,13,'h48rtq97c1kgu2dfgva8tulm9v','Mozilla/5.0 (Linux; Android 16; V2432 Build/BP2A.250605.031.A3_CS_V000L1; wv) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/159.0.8154.74 Mobile Safari/537.36 Instagram 458.0.0.58.163 Android (36/16; 330dpi; 720x1600; vivo; V2432; V2446; ','127.0.0.1','2026-12-16 23:47:24','2026-12-16 18:16:08'),(713,13,'v4ubo6sn3rhderfhs2p4ti7usm','Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/159.0.0.0 Mobile Safari/537.36','127.0.0.1','2026-12-16 23:54:31','2026-12-16 18:24:18'),(824,14,'3gt73si6tsm7vekdbl0uni0j45','Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/159.0.0.0 Mobile Safari/537.36','127.0.0.1','2026-12-17 16:50:20','2026-12-17 11:18:35'),(835,14,'ti5v5h6mv5gnekblrgqvta7md3','Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/159.0.0.0 Safari/537.36','127.0.0.1','2026-12-17 17:02:36','2026-12-17 11:20:21');
/*!40000 ALTER TABLE `bc_user_sessions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `bc_versions`
--

DROP TABLE IF EXISTS `bc_versions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bc_versions` (
  `version` int(11) NOT NULL,
  PRIMARY KEY (`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bc_versions`
--

LOCK TABLES `bc_versions` WRITE;
/*!40000 ALTER TABLE `bc_versions` DISABLE KEYS */;
INSERT INTO `bc_versions` VALUES (2),(3),(4),(5),(6),(7);
/*!40000 ALTER TABLE `bc_versions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `categories`
--

DROP TABLE IF EXISTS `categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `categories` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `slug` varchar(100) NOT NULL,
  `image` varchar(255) DEFAULT 'default-category.jpg',
  `description` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`)
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `categories`
--

LOCK TABLES `categories` WRITE;
/*!40000 ALTER TABLE `categories` DISABLE KEYS */;
INSERT INTO `categories` VALUES (6,'Premium Cookies','premium-cookies','cat_1786422634_110.webp','Explore our premium cookies, from rich chocolate favorites to buttery classics with a delicate crunch. Perfect for gifting, sharing, or enjoying with a cup of tea.','2026-08-11 04:08:06'),(7,'Butter Cookies','butter-cookies','cat_1786422762_848.jpg','Golden butter cookies with a rich, buttery flavor and a delicate crunch. Enjoy them with tea or coffee, share them with guests, or pack them in a gift box.','2026-08-11 04:08:45'),(8,'Chocolate Chip Cookies','chocolate-chip-cookies','cat_1786423128_940.webp','Golden cookies with crisp edges, soft centers, and rich chocolate chips in every bite. Enjoy them with a glass of milk or a cup of coffee.','2026-08-11 04:09:22'),(9,'Coconut Cookies','coconut-cookies','cat_1791869495_345.webp','Golden, crisp cookies with a light crunch and the sweet, nutty flavor of toasted coconut. Pair them with a cup of chai or coffee.','2026-10-13 05:31:35'),(10,'OatMeal Cookies','oatmeal-cookies','cat_1791871148_246.webp','Chewy cookies with golden edges, hearty oats, and a mellow sweetness. A classic treat to enjoy with a cup of tea or coffee.','2026-10-13 05:59:08'),(11,'Dry Fruits Cookies','dry-fruits-cookies','cat_1791877868_282.webp','Golden, buttery cookies with crunchy nuts and sweet, chewy dried fruit. Enjoy them with a cup of chai or add them to a festive gift box.','2026-10-13 07:51:08');
/*!40000 ALTER TABLE `categories` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `contact_messages`
--

DROP TABLE IF EXISTS `contact_messages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `contact_messages` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `subject` varchar(150) NOT NULL,
  `message` text NOT NULL,
  `status` varchar(20) DEFAULT 'Unread',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `contact_messages`
--

LOCK TABLES `contact_messages` WRITE;
/*!40000 ALTER TABLE `contact_messages` DISABLE KEYS */;
INSERT INTO `contact_messages` VALUES (1,'varun','rekhadodiya23@gmail.com','Order Tracking &amp; Status','issue','Unread','2026-08-11 07:22:44'),(2,'varundodiya','varun@gmail.com','Custom Bulk / Corporate Gifts','1000','Unread','2026-11-29 16:25:55');
/*!40000 ALTER TABLE `contact_messages` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `coupons`
--

DROP TABLE IF EXISTS `coupons`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `coupons` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `code` varchar(50) NOT NULL,
  `discount_percentage` decimal(5,2) NOT NULL,
  `min_order_amount` decimal(10,2) DEFAULT 0.00,
  `expiry_date` date NOT NULL,
  `status` enum('active','inactive') DEFAULT 'active',
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `coupons`
--

LOCK TABLES `coupons` WRITE;
/*!40000 ALTER TABLE `coupons` DISABLE KEYS */;
INSERT INTO `coupons` VALUES (1,'DELIGHT10',10.00,20.00,'2027-12-31','active'),(2,'CRUNCH20',20.00,50.00,'2027-12-31','active');
/*!40000 ALTER TABLE `coupons` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `order_items`
--

DROP TABLE IF EXISTS `order_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `order_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `price` decimal(10,2) NOT NULL,
  `quantity` int(11) NOT NULL,
  `variant_id` int(11) DEFAULT NULL,
  `variant_label` varchar(160) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `order_id` (`order_id`),
  KEY `product_id` (`product_id`),
  CONSTRAINT `order_items_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE,
  CONSTRAINT `order_items_ibfk_2` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=30 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `order_items`
--

LOCK TABLES `order_items` WRITE;
/*!40000 ALTER TABLE `order_items` DISABLE KEYS */;
INSERT INTO `order_items` VALUES (10,10,12,9.99,1,NULL,NULL),(11,11,15,8.56,1,NULL,NULL),(13,13,14,12.99,1,NULL,NULL),(14,14,12,9.99,1,NULL,NULL),(15,15,15,8.56,1,NULL,NULL),(16,16,15,8.56,1,NULL,NULL),(17,17,14,799.71,1,NULL,NULL),(18,18,15,450.00,1,NULL,NULL),(19,19,12,800.00,1,NULL,NULL),(20,19,17,500.00,1,NULL,NULL),(22,21,14,799.71,1,NULL,NULL),(23,22,18,799.71,1,NULL,NULL),(24,23,25,299.00,1,NULL,NULL),(25,24,12,800.00,1,NULL,NULL),(26,25,15,450.00,1,NULL,NULL),(27,26,26,1.00,1,NULL,NULL),(28,27,26,1.00,1,NULL,NULL);
/*!40000 ALTER TABLE `order_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `orders`
--

DROP TABLE IF EXISTS `orders`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `orders` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_number` varchar(50) NOT NULL,
  `user_id` int(11) NOT NULL,
  `subtotal` decimal(10,2) NOT NULL,
  `discount` decimal(10,2) DEFAULT 0.00,
  `total_amount` decimal(10,2) NOT NULL,
  `shipping_address` text NOT NULL,
  `payment_method` varchar(50) NOT NULL DEFAULT 'COD',
  `order_status` enum('Pending','Processing','Shipped','Delivered','Cancelled') DEFAULT 'Pending',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `delivery_type` varchar(30) DEFAULT 'standard',
  `shipping_fee` decimal(10,2) NOT NULL DEFAULT 0.00,
  `gift_wrap_fee` decimal(10,2) NOT NULL DEFAULT 0.00,
  `gift_message` varchar(255) DEFAULT NULL,
  `order_notes` text DEFAULT NULL,
  `coupon_code` varchar(50) DEFAULT NULL,
  `payment_status` varchar(30) NOT NULL DEFAULT 'Pending',
  `payment_reference` varchar(120) DEFAULT NULL,
  `tracking_number` varchar(80) DEFAULT NULL,
  `courier_name` varchar(80) DEFAULT NULL,
  `estimated_delivery` date DEFAULT NULL,
  `cancel_reason` varchar(255) DEFAULT NULL,
  `idempotency_key` varchar(64) DEFAULT NULL,
  `fulfillment_stage` varchar(40) DEFAULT 'Order Placed',
  PRIMARY KEY (`id`),
  UNIQUE KEY `order_number` (`order_number`),
  UNIQUE KEY `ux_bc_order_checkout` (`idempotency_key`),
  KEY `ix_bc_created_at` (`created_at`),
  KEY `ix_bc_order_status_created_at` (`order_status`,`created_at`),
  KEY `ix_bc_order_lookup` (`user_id`,`created_at`),
  CONSTRAINT `orders_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=29 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `orders`
--

LOCK TABLES `orders` WRITE;
/*!40000 ALTER TABLE `orders` DISABLE KEYS */;
INSERT INTO `orders` VALUES (10,'BC-20260910-9FB427',5,9.99,0.00,14.98,'Recipient: prince babariya\nPhone: 8799452835\nAddress: F-11/502 OPERA PALACE, LASKANA-KHOLVAD ROAD, Surat 394190\nCity: Surat 394190\nNotes: Ready jo to','COD','Cancelled','2026-09-10 16:01:04','standard',0.00,0.00,NULL,NULL,NULL,'Pending',NULL,NULL,NULL,NULL,NULL,NULL,'Cancelled'),(11,'BC-20260911-65CEE8',2,8.56,0.00,157.56,'Recipient: varundodiya\nPhone: 1234569875\nAddress: Surat,Gujarat, surat 395006\nCity: surat 395006\nNotes: ','COD','Delivered','2026-09-11 15:24:04','standard',0.00,0.00,NULL,NULL,NULL,'Pending',NULL,NULL,NULL,NULL,NULL,NULL,'Delivered'),(13,'BC-20260912-671724',7,12.99,0.00,161.99,'Recipient: yash lakhani\nPhone: 8849279029\nAddress: yash home\nCity: surat 395006\nNotes: ','COD','Processing','2026-09-12 03:29:39','standard',0.00,0.00,NULL,NULL,NULL,'Pending',NULL,NULL,NULL,NULL,NULL,NULL,'Processing'),(14,'BC-20260912-C3FA23',2,9.99,0.00,158.99,'Recipient: varundodiya\nPhone: 1234569875\nAddress: Surat,Gujarat, surat 395006\nCity: surat 395006\nNotes: ','COD','Pending','2026-09-12 03:31:13','standard',0.00,0.00,NULL,NULL,NULL,'Pending',NULL,NULL,NULL,NULL,NULL,NULL,'Order Placed'),(15,'BC-20261013-E2F92B',8,8.56,0.00,157.56,'Recipient: meet\nPhone: 1234567890\nAddress: Surat,Gujarat, surat 395006\nCity: surat 395006\nNotes: ','COD','Pending','2026-10-13 04:05:43','standard',0.00,0.00,NULL,NULL,NULL,'Pending',NULL,NULL,NULL,NULL,NULL,NULL,'Order Placed'),(16,'BC-20261013-B31232',8,8.56,0.00,157.56,'Recipient: meet\nPhone: 1234567890\nAddress: Surat,Gujarat, surat 395006, surat 395006\nCity: surat 395006\nNotes: ','COD','Pending','2026-10-13 04:07:22','standard',0.00,0.00,NULL,NULL,NULL,'Pending',NULL,NULL,NULL,NULL,NULL,NULL,'Order Placed'),(17,'BC-20261013-728A01',2,799.71,0.00,799.71,'Recipient: varundodiya\nPhone: 9725358466\nAddress: Surat,Gujarat, surat 395006\nCity: surat 395006\nNotes: ','COD','Processing','2026-10-13 05:23:20','standard',0.00,0.00,NULL,NULL,NULL,'Pending',NULL,NULL,NULL,NULL,NULL,NULL,'Processing'),(18,'BC-20261013-21BE24',2,450.00,0.00,450.00,'Recipient: varundodiya\nPhone: 9725358466\nAddress: Surat,Gujarat, surat 395006\nCity: surat 395006\nNotes: ','COD','Delivered','2026-10-13 05:25:01','standard',0.00,0.00,NULL,NULL,NULL,'Pending',NULL,NULL,NULL,NULL,NULL,NULL,'Delivered'),(19,'BC-20261013-74F417',2,1300.00,0.00,1300.00,'Recipient: varundodiya\nPhone: 9725358466\nAddress: Surat,Gujarat, surat 395006\nCity: surat 395006\nNotes: ','COD','Processing','2026-10-13 06:03:44','standard',0.00,0.00,NULL,NULL,NULL,'Pending',NULL,NULL,NULL,NULL,NULL,NULL,'Processing'),(21,'BC-20261013-6250E1',2,799.71,0.00,799.71,'Recipient: varundodiya\nPhone: 9725358466\nAddress: Surat,Gujarat, surat 395006\nCity: surat 395006\nNotes: ','COD','Processing','2026-10-13 07:48:27','standard',0.00,0.00,NULL,NULL,NULL,'Pending',NULL,NULL,NULL,NULL,NULL,NULL,'Processing'),(22,'BC-20261013-A2B73C',2,799.71,0.00,799.71,'Recipient: varundodiya\nPhone: 9725358466\nAddress: Surat,Gujarat, surat 395006\nCity: surat 395006\nNotes: ','COD','Delivered','2026-10-13 07:57:41','standard',0.00,0.00,NULL,NULL,NULL,'Pending',NULL,NULL,NULL,NULL,NULL,NULL,'Delivered'),(23,'BC-20261129-201893',2,299.00,59.80,239.20,'Recipient: varundodiya\nPhone: 9725358466\nAddress: Surat,Gujarat, surat 395006\nCity: surat 395006\nNotes: ','COD','Delivered','2026-11-29 16:27:24','standard',0.00,0.00,NULL,NULL,NULL,'Pending',NULL,NULL,NULL,NULL,NULL,NULL,'Delivered'),(24,'BC-20261130-ACA762',2,800.00,0.00,800.00,'Recipient: varundodiya\nPhone: 9725358466\nAddress: Surat,Gujarat, surat 395006\nCity: surat 395006\nNotes: ','COD','Delivered','2026-11-30 01:43:21','standard',0.00,0.00,NULL,NULL,NULL,'Pending',NULL,NULL,NULL,NULL,NULL,NULL,'Delivered'),(25,'BC-20261216-8210B7',2,450.00,0.00,499.00,'[Home] Recipient: varundodiya\nPhone: 9725358466\nAddress: Surat,Gujarat, surat 395006\nCity: surat, Gujarat - 394190','COD','Cancelled','2026-12-16 13:27:57','standard',49.00,0.00,'','cxnnvnxvnm',NULL,'Pending',NULL,NULL,NULL,'2026-12-17','n','5f496ce6152061e5121d26230218fc0b','Cancelled'),(26,'BC-20261216-5F5E71',2,1.00,0.00,1.00,'[Home] Recipient: varundodiya\nPhone: 9725358466\nAddress: Surat,Gujarat, surat 395006\nCity: surat, Gujarat - 394190','UPI','Pending','2026-12-16 14:02:49','standard',0.00,0.00,'','',NULL,'Paid','984269285720',NULL,NULL,'2026-12-17',NULL,'f1f4e473e2366d1b2b0d50e88e74374f','Order Placed'),(27,'BC-20261216-519D8A',2,1.00,0.00,1.00,'[Home] Recipient: varundodiya\nPhone: 9725358466\nAddress: Surat,Gujarat, surat 395006\nCity: surat, Gujarat - 394190','UPI','Pending','2026-12-16 16:02:25','standard',0.00,0.00,'','',NULL,'Paid','290200046031',NULL,NULL,'2026-12-17',NULL,'9d868ac0730833fab08140d51ac8de29','Order Placed');
/*!40000 ALTER TABLE `orders` ENABLE KEYS */;
UNLOCK TABLES;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER bc_upi_hold_v7 BEFORE UPDATE ON orders FOR EACH ROW
BEGIN
 IF OLD.payment_method='UPI' AND (NEW.payment_method<>'UPI' OR
 NEW.total_amount<>OLD.total_amount OR NEW.user_id<>OLD.user_id) THEN
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='UPI order details are locked';
 END IF;
 IF OLD.payment_method='UPI' AND OLD.payment_status='Pending' AND NEW.payment_status='Paid'
 AND NOT EXISTS(SELECT 1 FROM bc_upi_intents i WHERE i.order_id=OLD.id AND i.state='Paid' AND i.amount=OLD.total_amount) THEN
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='UPI receipt must be verified';
 END IF;
 IF NEW.payment_method='UPI' AND NEW.payment_status NOT IN ('Paid','Partially refunded')
 AND ((NEW.order_status NOT IN ('Pending','Cancelled') AND NOT (NEW.order_status <=> OLD.order_status))
 OR (NOT (NEW.fulfillment_stage <=> OLD.fulfillment_stage) AND NEW.order_status<>'Cancelled')) THEN
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Verify UPI before dispatch';
 END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;

--
-- Table structure for table `product_images`
--

DROP TABLE IF EXISTS `product_images`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `product_images` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `product_id` int(11) NOT NULL,
  `image_url` varchar(255) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `product_id` (`product_id`),
  CONSTRAINT `product_images_ibfk_1` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `product_images`
--

LOCK TABLES `product_images` WRITE;
/*!40000 ALTER TABLE `product_images` DISABLE KEYS */;
/*!40000 ALTER TABLE `product_images` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `product_specifications`
--

DROP TABLE IF EXISTS `product_specifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `product_specifications` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `product_id` int(11) NOT NULL,
  `spec_key` varchar(100) NOT NULL,
  `spec_value` varchar(255) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `product_id` (`product_id`),
  CONSTRAINT `product_specifications_ibfk_1` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `product_specifications`
--

LOCK TABLES `product_specifications` WRITE;
/*!40000 ALTER TABLE `product_specifications` DISABLE KEYS */;
/*!40000 ALTER TABLE `product_specifications` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `product_variants`
--

DROP TABLE IF EXISTS `product_variants`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `product_variants` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `product_id` int(11) NOT NULL,
  `label` varchar(80) NOT NULL,
  `weight` varchar(50) NOT NULL,
  `flavour` varchar(80) DEFAULT NULL,
  `price` decimal(10,2) NOT NULL,
  `discount_price` decimal(10,2) DEFAULT NULL,
  `stock` int(11) NOT NULL DEFAULT 0,
  `sku` varchar(64) DEFAULT NULL,
  `is_default` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `product_id` (`product_id`),
  CONSTRAINT `fk_pv_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `product_variants`
--

LOCK TABLES `product_variants` WRITE;
/*!40000 ALTER TABLE `product_variants` DISABLE KEYS */;
/*!40000 ALTER TABLE `product_variants` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `products`
--

DROP TABLE IF EXISTS `products`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `products` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `category_id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `slug` varchar(255) NOT NULL,
  `description` text NOT NULL,
  `ingredients` text DEFAULT NULL,
  `nutrition_facts` text DEFAULT NULL,
  `weight` varchar(50) NOT NULL,
  `price` decimal(10,2) NOT NULL,
  `discount_price` decimal(10,2) DEFAULT NULL,
  `stock` int(11) NOT NULL DEFAULT 0,
  `featured` tinyint(1) DEFAULT 0,
  `best_seller` tinyint(1) DEFAULT 0,
  `image` varchar(255) NOT NULL,
  `gallery` text DEFAULT NULL,
  `video` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `sku` varchar(64) DEFAULT NULL,
  `flavour` varchar(80) DEFAULT NULL,
  `is_eggless` tinyint(1) NOT NULL DEFAULT 1,
  `is_sugar_free` tinyint(1) NOT NULL DEFAULT 0,
  `is_gluten_free` tinyint(1) NOT NULL DEFAULT 0,
  `is_combo` tinyint(1) NOT NULL DEFAULT 0,
  `is_family_pack` tinyint(1) NOT NULL DEFAULT 0,
  `is_gift_hamper` tinyint(1) NOT NULL DEFAULT 0,
  `allergens` varchar(255) DEFAULT NULL,
  `storage_instructions` varchar(255) DEFAULT NULL,
  `shelf_life` varchar(100) DEFAULT NULL,
  `mfg_info` varchar(255) DEFAULT NULL,
  `expiry_info` varchar(150) DEFAULT NULL,
  `fssai_no` varchar(60) DEFAULT NULL,
  `calories_kcal` varchar(40) DEFAULT NULL,
  `protein_g` varchar(40) DEFAULT NULL,
  `sugar_g` varchar(40) DEFAULT NULL,
  `fat_g` varchar(40) DEFAULT NULL,
  `carbs_g` varchar(40) DEFAULT NULL,
  `views_count` int(11) NOT NULL DEFAULT 0,
  `eggless_verified` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`),
  KEY `category_id` (`category_id`),
  KEY `ix_bc_stock` (`stock`),
  CONSTRAINT `products_ibfk_1` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=28 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `products`
--

LOCK TABLES `products` WRITE;
/*!40000 ALTER TABLE `products` DISABLE KEYS */;
INSERT INTO `products` VALUES (11,6,'Chocolate Chip Cookies','chocolate-chip-cookies','Enjoy the classic taste of freshly baked cookies loaded with delicious chocolate chips. These cookies are soft, buttery, and perfectly sweet, with chocolate chips in every bite. A perfect snack for tea time, coffee breaks, or whenever you are craving something sweet.','Ingredients: Wheat Flour, Butter, Sugar, Chocolate Chips, Brown Sugar, Milk, Baking Powder, Vanilla Extract, Salt.','Nutrition Facts (per 100g):\r\n\r\nEnergy: 480 kcal\r\nProtein: 6g\r\nCarbohydrates: 65g\r\nTotal Fat: 22g\r\nSugars: 32g\r\nDietary Fiber: 2g\r\nSodium: 250mg','250g',350.00,NULL,49,1,1,'prod_1786422567_567.webp','[\"gallery_1786422567_5375.webp\",\"gallery_1786422567_5874.webp\"]','https://youtu.be/3xtSr5iIuTo?si=b37SX8NMWMRwkqnp','2026-08-11 04:29:27','BC-CK-0011',NULL,1,0,0,0,0,0,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,9,0),(12,7,'Chewy Double Chocolate Chip Cookies','chewy-double-chocolate-chip-cookies','For true chocolate lovers, our Double Chocolate Cookies are rich, soft, and packed with intense chocolate flavor. Made with a delicious chocolate cookie base and generous chocolate chips, these cookies offer a satisfying and indulgent treat in every bite.','Ingredients: Wheat Flour, Cocoa Powder, Butter, Sugar, Brown Sugar, Chocolate Chips, Milk, Baking Powder, Vanilla Extract, Salt.','Nutrition Facts (per 100g):\r\n\r\nEnergy: 500 kcal\r\nProtein: 6g\r\nCarbohydrates: 64g\r\nTotal Fat: 24g\r\nSugars: 36g\r\nDietary Fiber: 4g\r\nSodium: 240mg','250g',800.00,NULL,46,1,0,'prod_1786423028_354.webp','[\"gallery_1786423028_8950.jpg\",\"gallery_1786423028_8586.webp\"]','https://youtu.be/gf-er6Rbw5g?si=slDdwTUjBe3TUB9q','2026-08-11 04:37:08','BC-CK-0012',NULL,1,0,0,0,0,0,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,0,0),(13,8,'Double Chocolate Cookies','double-chocolate-cookies','For true chocolate lovers, our Double Chocolate Cookies are rich, soft, and packed with intense chocolate flavor. Made with a delicious chocolate cookie base and generous chocolate chips, these cookies offer a satisfying and indulgent treat in every bite.','Ingredients: Wheat Flour, Cocoa Powder, Butter, Sugar, Brown Sugar, Chocolate Chips, Milk, Baking Powder, Vanilla Extract, Salt','Nutrition Facts (per 100g):\r\n\r\nEnergy: 500 kcal\r\nProtein: 6g\r\nCarbohydrates: 64g\r\nTotal Fat: 24g\r\nSugars: 36g\r\nDietary Fiber: 4g\r\nSodium: 240mg','250g',459.00,NULL,48,1,1,'prod_1786423271_110.webp','[\"gallery_1786423271_7708.webp\",\"gallery_1786423271_6041.webp\",\"gallery_1786423271_4865.webp\",\"gallery_1786423271_1538.webp\"]','https://youtu.be/l_klpJRSDI8?si=LvqOu69ppHbelPlf','2026-08-11 04:41:11','BC-CK-0013',NULL,1,0,0,0,0,0,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,0,0),(14,6,'Classic Golden Cookies','classic-golden-cookies','Cookies are most commonly baked until crisp or else for just long enough to ensure a soft interior. Other types of cookies are not baked at all, such as varieties of peanut butter cookies that use solidified chocolate rather than set eggs and wheat gluten as a binder. Cookies are produced in a wide variety of styles, using an array of ingredients including sugars, spices, chocolate, butter, peanut butter, nuts, or dried fruits.','Flour – Usually all-purpose flour is used as the base to provide structure to the cookie dough. Some variations use whole wheat flour, oat flour, or gluten-free alternatives for different textures and nutritional profiles.\r\nSugar – Granulated sugar, brown sugar, or a combination of both is used for sweetness. Brown sugar adds moisture and a chewier texture, while white sugar contributes to crispiness.\r\nFat – Butter is the most common fat used, but margarine, shortening, or oil can also be used. Fat provides flavor, tenderness, and contributes to the texture of the cookie.\r\nEggs – Eggs act as binders, helping to hold the dough together, provide moisture, and contribute to the cookie&#039;s structure and color.\r\nLeavening Agents – Baking powder or baking soda is added to help the cookies rise and achieve the desired lightness or texture. The type and amount affect whether the final cookie is soft, chewy, or crisp.\r\nFlavorings – Vanilla extract is the most common, but other flavorings like almond, lemon, or spices such as cinnamon and nutmeg can be added.','Calories: 446–514 kcal depending on type ( \r\n3\r\n).\r\nCarbohydrates: 63–74 g, with sugars composing 21–23 g \r\nDietary Fiber: 1–4 g, depending on ingredients \r\nProtein: 3.5–6.9 g \r\nTotal Fat: 13–26 g, including saturated fat 3–17 g \r\nCholesterol: 0–2 mg\r\nSodium: 182–407 mg \r\nWater content: 3–5.7 g','250g',799.71,NULL,47,1,1,'prod_1786430114_382.webp','[\"gallery_1786430114_1953.webp\",\"gallery_1786430114_1419.webp\",\"gallery_1786430114_1220.webp\"]','https://youtu.be/77B_GLBhXGs?si=oCJuMYITnNb7rFq5','2026-08-11 06:35:14','BC-CK-0014',NULL,1,0,0,0,0,0,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,2,0),(15,6,'special coockies','special-coockies','special','','','250g',450.00,NULL,45,0,1,'prod_1789052018_339.webp','[\"gallery_1789052018_7825.jpg\",\"gallery_1789052018_6135.webp\",\"gallery_1789052018_6151.jpg\",\"gallery_1789052018_4604.webp\"]','https://youtu.be/l_klpJRSDI8?si=LvqOu69ppHbelPlf','2026-09-10 14:53:38','BC-CK-0015',NULL,1,0,0,0,0,0,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,1,0),(16,9,'new coockies','new-coockies','handcraft','suggar','carbon','250g',800.00,NULL,50,1,0,'prod_1791869633_327.webp','[\"gallery_1791869633_2623.webp\",\"gallery_1791869633_8491.webp\",\"gallery_1791869633_9119.webp\",\"gallery_1791869633_1735.webp\"]','','2026-10-13 05:33:53','BC-CK-0016',NULL,1,0,0,0,0,0,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,0,0),(17,10,'Best Cookies','best-cookies','Biscuite','sugar','','250g',500.00,NULL,49,0,0,'prod_1791871286_362.webp','[\"gallery_1791871286_3753.webp\",\"gallery_1791871286_9489.webp\",\"gallery_1791871286_7095.webp\"]','','2026-10-13 06:01:26','BC-CK-0017',NULL,1,0,0,0,0,0,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,0,0),(18,11,'Classic Golden Cookies new','classic-golden-cookies-new','handcrafted','','','250g',799.71,NULL,49,1,1,'prod_1791878226_368.webp','[\"gallery_1791878226_8817.webp\",\"gallery_1791878226_7261.webp\",\"gallery_1791878226_7681.webp\",\"gallery_1791878226_7703.webp\",\"gallery_1791878226_3512.webp\"]','https://youtu.be/77B_GLBhXGs?si=oCJuMYITnNb7rFq5','2026-10-13 07:57:06','BC-CK-0018',NULL,1,0,0,0,0,0,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,0,0),(25,9,'Coconut Crunch Cookies','coconut-crunch-cookies','Enjoy the tropical taste of coconut in every crunchy bite. These golden cookies combine sweetness with the natural flavour of coconut.','Wheat Flour, Desiccated Coconut, Butter, Sugar, Milk Powder, Vanilla Extract, Baking Powder, Salt.','Energy 485 kcal, Protein 5g, Carbohydrates 65g, Sugar 23g, Fat 23g, Saturated Fat 16g, Fibre 4g.','250g',299.00,NULL,0,0,1,'prod_1795969140_525.webp','[\"gallery_1795969140_3471.webp\",\"gallery_1795969140_6062.webp\",\"gallery_1795969140_7266.webp\"]','','2026-11-29 16:19:00','BC-CK-0025',NULL,1,0,0,0,0,0,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,0,0),(26,6,'Double Classic Golden Cookies','double-classic-golden-cookies','handcraft using traditional recipe 100%','wheat flour','fat 8g','250g',845.00,1.00,48,0,1,'prod_1797430361_414.webp','','','2026-11-30 01:46:16','BC-CK-0026',NULL,1,0,0,0,0,0,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,5,0);
/*!40000 ALTER TABLE `products` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `reviews`
--

DROP TABLE IF EXISTS `reviews`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `reviews` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `product_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `rating` int(11) NOT NULL CHECK (`rating` between 1 and 5),
  `comment` text NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `title` varchar(150) DEFAULT NULL,
  `photo` varchar(255) DEFAULT NULL,
  `verified_purchase` tinyint(1) NOT NULL DEFAULT 0,
  `helpful_count` int(11) NOT NULL DEFAULT 0,
  `admin_reply` text DEFAULT NULL,
  `admin_replied_at` datetime DEFAULT NULL,
  `status` enum('approved','hidden','flagged') NOT NULL DEFAULT 'approved',
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  KEY `ix_bc_created_at` (`created_at`),
  KEY `ix_bc_catalog_reviews` (`product_id`,`status`,`created_at`),
  CONSTRAINT `reviews_ibfk_1` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
  CONSTRAINT `reviews_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `reviews`
--

LOCK TABLES `reviews` WRITE;
/*!40000 ALTER TABLE `reviews` DISABLE KEYS */;
/*!40000 ALTER TABLE `reviews` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `avatar` varchar(255) DEFAULT 'default-avatar.png',
  `role` varchar(20) NOT NULL DEFAULT 'user',
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB AUTO_INCREMENT=19 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `users`
--

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
INSERT INTO `users` VALUES (1,'VARUN DODIYA','rekhadodiya23@gmail.com','$2y$10$5qRxDpd5mjTEMv1l2yz4D.b5LMjhZmqp.LPLBsTuUgjnx0MXv1T7W','+919725358466',NULL,'2026-07-31 09:49:58','default-avatar.png','user'),(2,'varundodiya','varun@gmail.com','$2y$10$IfA6Pd2TrPA57WA6624E7.CxJK9Bq0tKKg92TJtVf5b/gStxly4vq','9725358466','Surat,Gujarat, surat 395006','2026-08-04 12:06:50','avatar_2_1786433706.jpeg','user'),(5,'prince babariya','prince01@gmail.com','$2y$10$yna0Z77gkbWv69ECd8RNh.3Vgflf6neAll2PHgW/L2aK88XxfS0De','8799452835','F-11/502 OPERA PALACE, LASKANA-KHOLVAD ROAD, Surat 394190','2026-09-10 15:47:32','default-avatar.png','user'),(6,'meet galathiya','meet01@gmail.com','$2y$10$LbPaZevZdEktA0XngoS7deOvyDB8HvfeM6qOUvFptwa8c3Khf7x9.','9662741084','meet homes, surat 395006','2026-09-10 15:48:37','default-avatar.png','user'),(7,'yash lakhani','yash01@gmail.com','$2y$10$/APMyuQBO2nbg1sGW1you.rJLPUd5Jj2vBObw3LfflDUnzKbOSxP.','8849279029','yash home, surat 395006','2026-09-10 15:49:40','default-avatar.png','user'),(8,'meet','meet123@gmail.com','$2y$10$4BTdvhvgAig3ETz/2ikGqepflNYpPH/xAhih.nCjyVqQ/hm/Zbjny','1234567890','Surat,Gujarat, surat 395006, surat 395006','2026-10-13 04:04:06','default-avatar.png','user'),(12,'Varun dodiya','varundodiya127@gmail.com','$2y$10$52EJ85jJg19miHUfHlMlx.rMmpcPQni60QOLVM1rfoCe9OKeheHVa','+919725358466',NULL,'2026-12-16 18:14:55','default-avatar.png','user'),(13,'Varun','varun12@gmail.com','$2y$10$T/YYGe4u5LihqFBV.GfwEO3j5AMd/q4uSADRT/UzhNCmNqMxoUeBK','9725358466',NULL,'2026-12-16 18:15:48','default-avatar.png','user'),(14,'Varun','varundodiya1276@gmail.com','$2y$10$2NAUgtsxX1aRdRgtY6OdWuV9raAmgmAi6lwPL8gEBSkK/QiVE6ID2','9725358466',NULL,'2026-12-17 11:18:15','default-avatar.png','user');
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `wishlist`
--

DROP TABLE IF EXISTS `wishlist`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `wishlist` (
  `user_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  PRIMARY KEY (`user_id`,`product_id`),
  KEY `product_id` (`product_id`),
  CONSTRAINT `wishlist_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `wishlist_ibfk_2` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `wishlist`
--

LOCK TABLES `wishlist` WRITE;
/*!40000 ALTER TABLE `wishlist` DISABLE KEYS */;
/*!40000 ALTER TABLE `wishlist` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Dumping routines for database 'buttercrunch_db'
--
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-12-28  8:10:35
