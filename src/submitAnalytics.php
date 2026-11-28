<?php
require_once("config.php");

try{
	$link = new PDO("mysql:dbname=" . DB_DATABASE . ";host=" . DB_HOST . ";", DB_USER, DB_PASSWORD);
	$link->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
}
catch(PDOException $e){
	error_log($e->getMessage());
	exit;
}

date_default_timezone_set('UTC');

if(!isset($_POST["i"]) || !isset($_POST["userID"]) || !is_string($_POST["i"]) || !is_string($_POST["userID"])){
	exit;
}

$today = intval(date("U", strtotime("today")));
$inputData = json_decode(urldecode($_POST["i"]), true);
if(!is_array($inputData) || !isset($inputData["allCourses"]) || !is_array($inputData["allCourses"])){
	exit;
}
$uid = $_POST["userID"];
$inputData["timestamp"] = time();

$new = 0;
$returning = 0;

/**
 * Returns the next id for the given table (one more than the current largest id)
 *
 * @param PDO $link
 * @param string $table
 * @return int
 */
function nextId(PDO $link, $table){
	$q = $link->query("SELECT `id` FROM `" . $table . "` ORDER BY `id` DESC LIMIT 1");
	$row = $q->fetch(PDO::FETCH_NUM);

	return ($row === false ? 0 : intval($row[0])) + 1;
}

try{
	$q = $link->prepare("SELECT `userID`, `history`, `Last Time` FROM `byUser` WHERE `userID` = :uid LIMIT 1");
	$q->bindValue(":uid", $uid, PDO::PARAM_STR);
	$q->execute();
	$row = $q->fetch(PDO::FETCH_ASSOC);
	if($row !== false && isset($row["history"])){
		$prev = json_decode($row["history"], true);
		if(!is_array($prev)){
			$prev = [];
		}
		array_push($prev, $inputData);
		if(intval($row["Last Time"]) >= $today){
			$returning = 0;
		}
		else{
			$returning = 1;
		}
		$q = $link->prepare("UPDATE `byUser` SET `history` = :history, `Last Time` = :lastTime,
			`numLookups` = `numLookups` + 1 WHERE `userID` = :uid");
		$q->bindValue(":history", json_encode($prev), PDO::PARAM_STR);
		$q->bindValue(":lastTime", time(), PDO::PARAM_INT);
		$q->bindValue(":uid", $uid, PDO::PARAM_STR);
		$q->execute();
	}
	else{
		$q = $link->prepare("INSERT INTO `byUser` (`id`, `userID`, `history`, `numLookups`, `First Time`, `Last Time`)
			VALUES (:id, :uid, :history, 1, :firstTime, :lastTime)");
		$q->bindValue(":id", nextId($link, "byUser"), PDO::PARAM_INT);
		$q->bindValue(":uid", $uid, PDO::PARAM_STR);
		$q->bindValue(":history", json_encode([$inputData]), PDO::PARAM_STR);
		$q->bindValue(":firstTime", time(), PDO::PARAM_INT);
		$q->bindValue(":lastTime", time(), PDO::PARAM_INT);
		$q->execute();
		$new = 1;
	}

	$q = $link->prepare("INSERT INTO `byLookup` (`id`, `userID`, `lookup`, `timestamp`, `numCourses`)
		VALUES (:id, :uid, :lookup, :timestamp, :numCourses)");
	$q->bindValue(":id", nextId($link, "byLookup"), PDO::PARAM_INT);
	$q->bindValue(":uid", $uid, PDO::PARAM_STR);
	$q->bindValue(":lookup", json_encode($inputData), PDO::PARAM_STR);
	$q->bindValue(":timestamp", time(), PDO::PARAM_INT);
	$q->bindValue(":numCourses", count($inputData["allCourses"]), PDO::PARAM_INT);
	$q->execute();

	// Count lookups per field of study. Field of study values are used as column names, so only accept short,
	// purely alphabetic values (ex. CMSC)
	$fos = [];
	foreach($inputData["allCourses"] as $v){
		if(!is_array($v) || !isset($v["FOS"]) || !is_string($v["FOS"]) || !preg_match('/^[A-Za-z]{1,10}$/', $v["FOS"])){
			continue;
		}
		$k = strtoupper($v["FOS"]);
		if(!isset($fos[$k])){
			$fos[$k] = 1;
		}
		else{
			$fos[$k] = $fos[$k] + 1;
		}
	}

	$existingColumns = [];
	foreach($link->query("SHOW COLUMNS FROM `byLookup`")->fetchAll(PDO::FETCH_ASSOC) as $column){
		$existingColumns[strtoupper($column["Field"])] = true;
	}

	foreach($fos as $k => $v){
		if(!isset($existingColumns[$k])){
			$link->exec("ALTER TABLE `byLookup` ADD `" . $k . "` INT NOT NULL DEFAULT '0'");
			$existingColumns[$k] = true;
		}
		$q = $link->prepare("UPDATE `byLookup` SET `" . $k . "` = :count WHERE `userID` = :uid");
		$q->bindValue(":count", $v, PDO::PARAM_INT);
		$q->bindValue(":uid", $uid, PDO::PARAM_STR);
		$q->execute();
	}

	$result = $link->query("SELECT * FROM `byDay` ORDER BY `day` DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
	if($result !== false && intval($result["day"]) == $today){
		$q = $link->prepare("UPDATE `byDay` SET `new` = `new` + :new, `returning` = `returning` + :returning,
			`numLookups` = `numLookups` + 1 WHERE `day` = :day");
	}
	else{
		$q = $link->prepare("INSERT INTO `byDay` (`day`, `new`, `returning`, `numLookups`)
			VALUES (:day, :new, :returning, 1)");
	}
	$q->bindValue(":day", $today, PDO::PARAM_INT);
	$q->bindValue(":new", $new, PDO::PARAM_INT);
	$q->bindValue(":returning", $returning, PDO::PARAM_INT);
	$q->execute();
}
catch(PDOException $e){
	error_log($e->getMessage());
}
