-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 26, 2026 at 05:24 PM
-- Server version: 10.11.19-MariaDB
-- PHP Version: 8.5.13

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `iium lost&found`
--

DELIMITER $$
--
-- Procedures
--
CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_ListLostItemsByLocation` (IN `p_LocationID` INT)   BEGIN
    DECLARE done INT DEFAULT FALSE;
    DECLARE v_ItemID INT;
    DECLARE v_ItemName VARCHAR(100);
    DECLARE v_Description TEXT;
    DECLARE v_DateLost DATE;
    DECLARE v_ReportedBy VARCHAR(100);

    DECLARE cur_lost_items CURSOR FOR
        SELECT i.ItemID, i.ItemName, i.Description, i.DateLost, u.Name
        FROM item i
        JOIN user u ON i.UserID = u.UserID
        WHERE i.LocationID = p_LocationID AND i.Status = 'Lost';

    DECLARE CONTINUE HANDLER FOR NOT FOUND SET done = TRUE;

    DROP TEMPORARY TABLE IF EXISTS temp_lost_summary;
    CREATE TEMPORARY TABLE temp_lost_summary (
        ItemID INT,
        ItemName VARCHAR(100),
        Description TEXT,
        DateLost DATE,
        ReportedBy VARCHAR(100)
    );

    OPEN cur_lost_items;

    read_loop: LOOP
        FETCH cur_lost_items INTO v_ItemID, v_ItemName, v_Description, v_DateLost, v_ReportedBy;
        IF done THEN
            LEAVE read_loop;
        END IF;

        INSERT INTO temp_lost_summary VALUES (v_ItemID, v_ItemName, v_Description, v_DateLost, v_ReportedBy);
    END LOOP;

    CLOSE cur_lost_items;

    SELECT * FROM temp_lost_summary;
    DROP TEMPORARY TABLE IF EXISTS temp_lost_summary;
END$$

CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_ReportNewItem` (IN `p_UserID` INT, IN `p_ItemName` VARCHAR(100), IN `p_Description` TEXT, IN `p_Status` VARCHAR(20), IN `p_DateEvent` DATE, IN `p_CategoryID` INT, IN `p_LocationID` INT)   BEGIN
    IF p_Status = 'Lost' THEN
        INSERT INTO item (UserID, ItemName, Description, Status, DateLost, DateFound, CategoryID, LocationID)
        VALUES (p_UserID, p_ItemName, p_Description, p_Status, p_DateEvent, NULL, p_CategoryID, p_LocationID);
    ELSE
        INSERT INTO item (UserID, ItemName, Description, Status, DateLost, DateFound, CategoryID, LocationID)
        VALUES (p_UserID, p_ItemName, p_Description, p_Status, NULL, p_DateEvent, p_CategoryID, p_LocationID);
    END IF;
END$$

--
-- Functions
--
CREATE DEFINER=`root`@`localhost` FUNCTION `fn_GetItemLocation` (`p_ItemID` INT) RETURNS VARCHAR(100) CHARSET utf8mb4 COLLATE utf8mb4_general_ci DETERMINISTIC BEGIN
    DECLARE v_locName VARCHAR(100);
    SELECT l.LocationName INTO v_locName
    FROM location l
    JOIN item i ON l.LocationID = i.LocationID
    WHERE i.ItemID = p_ItemID;
    RETURN v_locName;
END$$

CREATE DEFINER=`root`@`localhost` FUNCTION `fn_TotalUserReports` (`p_UserID` INT) RETURNS INT(11) DETERMINISTIC BEGIN
    DECLARE v_total INT;
    SELECT COUNT(*) INTO v_total
    FROM item
    WHERE UserID = p_UserID;
    RETURN v_total;
END$$

DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `category`
--

CREATE TABLE `category` (
  `CategoryID` int(11) NOT NULL,
  `CategoryName` varchar(50) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `category`
--

INSERT INTO `category` (`CategoryID`, `CategoryName`) VALUES
(1, 'Electronics'),
(2, 'Wallet / ID'),
(3, 'Books / Notes'),
(4, 'Clothing'),
(5, 'Keys'),
(6, 'Bag / Backpack'),
(7, 'Jewellery / Accessories'),
(8, 'Sports'),
(9, 'Personal Care'),
(10, 'Other');

-- --------------------------------------------------------

--
-- Table structure for table `claim`
--

CREATE TABLE `claim` (
  `ClaimID` int(11) NOT NULL,
  `UserID` int(11) NOT NULL,
  `ItemID` int(11) NOT NULL,
  `ClaimStatus` enum('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending',
  `ClaimDate` timestamp NULL DEFAULT current_timestamp(),
  `Remarks` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `claim`
--

INSERT INTO `claim` (`ClaimID`, `UserID`, `ItemID`, `ClaimStatus`, `ClaimDate`, `Remarks`) VALUES
(1, 2, 1, 'Pending', '2026-12-19 08:00:00', 'This black wallet is mine; it has a soft pink keychain and contains my student card inside.'),
(2, 4, 4, 'Approved', '2026-12-19 08:05:00', 'That matric card belongs to me. My full name is Siti Nurhaliza with matric number 2218820.'),
(3, 6, 7, 'Approved', '2026-12-19 08:10:00', 'This Toyota car key fob is mine; I have the spare key with me to unlock my car as proof.'),
(4, 9, 10, 'Approved', '2026-12-19 08:15:00', 'That driving license belongs to me, Zulkifli Omar, and the IC number matches my staff ID.'),
(5, 5, 2, 'Rejected', '2026-12-19 08:20:00', 'I think this is my photocard that I dropped near the Main Hall earlier today.'),
(6, 7, 3, 'Pending', '2026-12-19 08:25:00', 'This One Piece manga is mine; I wrote my name on the inside cover and left a bookmark inside.'),
(7, 8, 6, 'Approved', '2026-12-19 08:30:00', 'This 64GB USB drive is mine; inside it has a folder named BIIT1301_Project and my assignment files.'),
(8, 3, 8, 'Pending', '2026-12-19 08:35:00', 'That size M blue hoodie is mine; there is a small embroidered logo on the left sleeve.'),
(10, 10, 10, 'Approved', '2026-12-19 08:45:00', 'This driving license is mine; I lost it near the mosque ablution area after Zohor prayer.');

-- --------------------------------------------------------

--
-- Table structure for table `item`
--

CREATE TABLE `item` (
  `ItemID` int(11) NOT NULL,
  `UserID` int(11) NOT NULL,
  `ItemName` varchar(100) NOT NULL,
  `Description` text NOT NULL,
  `Status` enum('Lost','Found','Claimed','Returned') NOT NULL,
  `DateLost` date DEFAULT NULL,
  `DateFound` date DEFAULT NULL,
  `DateReported` timestamp NOT NULL DEFAULT current_timestamp(),
  `CategoryID` int(11) NOT NULL,
  `LocationID` int(11) NOT NULL,
  `ImagePath` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `item`
--

INSERT INTO `item` (`ItemID`, `UserID`, `ItemName`, `Description`, `Status`, `DateLost`, `DateFound`, `DateReported`, `CategoryID`, `LocationID`, `ImagePath`) VALUES
(1, 1, 'Black Wallet', 'near the cafeteria, it has a soft pink keychain', 'Lost', '2026-12-14', NULL, '2026-12-14 05:37:44', 6, 5, NULL),
(2, 1, 'Keonho Photocard Limited Edition', '0', 'Found', NULL, '2026-12-14', '2026-12-14 05:38:56', 7, 3, NULL),
(3, 1, 'One piece manga', 'second floor, near musolla', 'Found', NULL, '2026-12-16', '2026-12-16 07:58:42', 3, 1, 'uploads/item_6b22b5326be82.jpg'),
(4, 3, 'IIUM Matric Card', 'Found near main entrance gate', 'Claimed', NULL, '2026-12-15', '2026-12-19 08:05:00', 2, 4, NULL),
(5, 4, 'Scientific Calculator', 'Casio fx-570EX with name sticker', 'Lost', '2026-12-12', NULL, '2026-12-19 08:10:00', 1, 1, NULL),
(6, 5, 'USB Flash Drive 64GB', 'Silver metal drive on lanyard', 'Found', NULL, '2026-12-16', '2026-12-19 08:15:00', 10, 4, NULL),
(7, 6, 'Car Key Fob', 'Toyota key with leather pouch', 'Claimed', NULL, '2026-12-10', '2026-12-19 08:20:00', 5, 6, NULL),
(8, 7, 'Blue Hoodie', 'Size M, left on lecture hall chair', 'Found', NULL, '2026-12-11', '2026-12-19 08:25:00', 4, 3, NULL),
(9, 8, 'AirPods Pro', 'White case with minor scratch', 'Lost', '2026-12-13', NULL, '2026-12-19 08:30:00', 1, 2, NULL),
(10, 9, 'Driving License Card', 'Found near mosque wudhu area', 'Returned', NULL, '2026-12-08', '2026-12-19 08:35:00', 9, 9, NULL),
(12, 2, 'HP Laptop Charger 65W', 'Left at KICT Level 1 study area', 'Lost', '2026-12-22', NULL, '2026-12-26 11:30:52', 1, 4, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `location`
--

CREATE TABLE `location` (
  `LocationID` int(11) NOT NULL,
  `LocationName` varchar(100) NOT NULL,
  `Campus` varchar(50) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `location`
--

INSERT INTO `location` (`LocationID`, `LocationName`, `Campus`) VALUES
(1, 'Library', 'Gombak'),
(2, 'Cafeteria', 'Gombak'),
(3, 'Main Hall', 'Gombak'),
(4, 'Kulliyyah of ICT', 'Gombak'),
(5, 'Mahallah Ali', 'Gombak'),
(6, 'Sports Complex', 'Gombak'),
(7, 'Kulliyyah of Medicine', 'Kuantan'),
(8, 'Kulliyyah of Pharmacy', 'Kuantan'),
(9, 'Sultan Haji Ahmad Shah Mosque', 'Gombak'),
(10, 'Kulliyah of Science', 'Kuantan');

-- --------------------------------------------------------

--
-- Table structure for table `notification`
--

CREATE TABLE `notification` (
  `NotificationID` int(11) NOT NULL,
  `ItemID` int(11) NOT NULL,
  `SenderUserID` int(11) NOT NULL,
  `Message` text NOT NULL,
  `NotifStatus` enum('Unread','Read') DEFAULT 'Unread',
  `NotifDate` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `notification`
--

INSERT INTO `notification` (`NotificationID`, `ItemID`, `SenderUserID`, `Message`, `NotifStatus`, `NotifDate`) VALUES
(1, 1, 2, 'i found this at the vending machine near cafeteria', 'Read', '2026-12-19 07:50:10'),
(2, 2, 3, 'I saw someone drop a photocard near Main Hall stage.', 'Unread', '2026-12-19 08:05:00'),
(3, 3, 4, 'Is the One Piece manga still at the Library counter?', 'Read', '2026-12-19 08:10:00'),
(4, 4, 5, 'My friend lost her matric card around KICT yesterday.', 'Unread', '2026-12-19 08:15:00'),
(5, 5, 6, 'Please check the lost and found box at Library level 1.', 'Unread', '2026-12-19 08:20:00'),
(6, 6, 7, 'I can confirm the brand and lanyard color of the USB.', 'Read', '2026-12-19 08:25:00'),
(7, 7, 10, 'Claim approved. Owner may collect key at office.', 'Read', '2026-12-19 08:30:00'),
(8, 8, 8, 'Blue hoodie has been kept safely by the class rep.', 'Unread', '2026-12-19 08:35:00'),
(9, 9, 9, 'Found a white earphone case near ICT Cafeteria.', 'Unread', '2026-12-19 08:40:00'),
(10, 10, 10, 'Item successfully returned to the owner.', 'Read', '2026-12-19 08:45:00');

-- --------------------------------------------------------

--
-- Table structure for table `user`
--

CREATE TABLE `user` (
  `UserID` int(11) NOT NULL,
  `Name` varchar(100) NOT NULL,
  `Email` varchar(150) NOT NULL,
  `MatricNo` varchar(20) DEFAULT NULL,
  `Password` varchar(255) NOT NULL,
  `Role` enum('Student','Staff','Admin') NOT NULL DEFAULT 'Student'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `user`
--

INSERT INTO `user` (`UserID`, `Name`, `Email`, `MatricNo`, `Password`, `Role`) VALUES
(1, 'Test Student', 'test@student.iium.edu.my', '2112345', '$2y$12$TIFrctJ36UpKBWMkuh3yqex6VQW1HUVFru0N1YxrGUQfSOgS/jBNa', 'Student'),
(2, 'Hadzja Syaffea', 'meow@student.iium.edu.my', '2212345', '$2y$12$97bpDWtZklvzSITmN99yBe9Yqmmr5FqPOa4VXulD92I2xpphDhb3u', 'Student'),
(3, 'Aiman Hakim', 'aiman.hakim@live.iium.edu.my', '2214511', 'pass123', 'Student'),
(4, 'Siti Nurhaliza', 'siti.n@student.iium.edu.my', '2218820', 'Pass321!', 'Student'),
(5, 'Farah Nadia', 'farah.nadia@live.iiu.edu.my', '2310492', 'Farah123@', 'Student'),
(6, 'Luqman', 'luqman@student.iium.edu.my', '2415596', 'Luq@123', 'Student'),
(7, 'Amirul Ashraf', 'amirul.a@live.iium.edu.my', '2119034', 'Aamirul34#', 'Student'),
(8, 'Hana Sofea', 'hana.sofea@live.iium.edu.my', '2315567', 'Softie123', 'Student'),
(9, 'Zulkifli Omar', 'zulkifli.o@iium.edu.my', 'STF0144', 'ZulMar@44', 'Staff'),
(10, 'Admin Desk', 'lostfound.admin@iium.edu.my', NULL, 'admin123', 'Admin'),
(11, 'Balqis', 'balqis@student.iium.edu.my', '2319901', '$2y$12$hr72E3Tl7VFxC8wbbEw3.eEXY3hY9eWnTyF5aMIc2Pq1gXbCChv0C', 'Student'),
(12, 'Adam', 'admin.hub@iium.edu.my', '1234567', '$2y$12$.AtJEU.3YNDKVVSxAfkDXOeH/.ep/n5xopNV/5s540VG0m7IR6p7C', 'Admin');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `category`
--
ALTER TABLE `category`
  ADD PRIMARY KEY (`CategoryID`);

--
-- Indexes for table `claim`
--
ALTER TABLE `claim`
  ADD PRIMARY KEY (`ClaimID`),
  ADD KEY `UserID` (`UserID`),
  ADD KEY `ItemID` (`ItemID`);

--
-- Indexes for table `item`
--
ALTER TABLE `item`
  ADD PRIMARY KEY (`ItemID`),
  ADD KEY `UserID` (`UserID`),
  ADD KEY `CategoryID` (`CategoryID`),
  ADD KEY `LocationID` (`LocationID`);

--
-- Indexes for table `location`
--
ALTER TABLE `location`
  ADD PRIMARY KEY (`LocationID`);

--
-- Indexes for table `notification`
--
ALTER TABLE `notification`
  ADD PRIMARY KEY (`NotificationID`),
  ADD KEY `ItemID` (`ItemID`),
  ADD KEY `SenderUserID` (`SenderUserID`);

--
-- Indexes for table `user`
--
ALTER TABLE `user`
  ADD PRIMARY KEY (`UserID`),
  ADD UNIQUE KEY `Email` (`Email`),
  ADD UNIQUE KEY `MatricNo` (`MatricNo`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `category`
--
ALTER TABLE `category`
  MODIFY `CategoryID` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `claim`
--
ALTER TABLE `claim`
  MODIFY `ClaimID` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `item`
--
ALTER TABLE `item`
  MODIFY `ItemID` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT for table `location`
--
ALTER TABLE `location`
  MODIFY `LocationID` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `notification`
--
ALTER TABLE `notification`
  MODIFY `NotificationID` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT for table `user`
--
ALTER TABLE `user`
  MODIFY `UserID` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `claim`
--
ALTER TABLE `claim`
  ADD CONSTRAINT `claim_ibfk_1` FOREIGN KEY (`UserID`) REFERENCES `user` (`UserID`),
  ADD CONSTRAINT `claim_ibfk_2` FOREIGN KEY (`ItemID`) REFERENCES `item` (`ItemID`);

--
-- Constraints for table `item`
--
ALTER TABLE `item`
  ADD CONSTRAINT `item_ibfk_1` FOREIGN KEY (`UserID`) REFERENCES `user` (`UserID`),
  ADD CONSTRAINT `item_ibfk_2` FOREIGN KEY (`LocationID`) REFERENCES `location` (`LocationID`),
  ADD CONSTRAINT `item_ibfk_3` FOREIGN KEY (`CategoryID`) REFERENCES `category` (`CategoryID`);

--
-- Constraints for table `notification`
--
ALTER TABLE `notification`
  ADD CONSTRAINT `notification_ibfk_1` FOREIGN KEY (`ItemID`) REFERENCES `item` (`ItemID`),
  ADD CONSTRAINT `notification_ibfk_2` FOREIGN KEY (`SenderUserID`) REFERENCES `user` (`UserID`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
