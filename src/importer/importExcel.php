<?php

// When this file is run directly (instead of being included by upload.php) only allow it from the command line,
// since it wipes and reloads the course database. Usage: php importExcel.php [path/to/file.xlsx]
if(basename(__FILE__) == basename($_SERVER["SCRIPT_FILENAME"])){
	if(PHP_SAPI !== 'cli'){
		http_response_code(403);
		echo "This script can only be run from the command line. Use upload.php to import from a browser.";
		exit;
	}
	importExcel(isset($argv[1]) ? $argv[1] : dirname(__FILE__) . '/Fall_2018.xlsx');
}

/**
 * Quotes a MySQL identifier (ex. a column name) so that it can be safely used in a query
 *
 * @param string $identifier
 * @return string
 */
function quoteIdentifier($identifier){
	return "`" . str_replace("`", "``", $identifier) . "`";
}

function importExcel($filepath){
	require_once dirname(__FILE__) . '/Classes/PHPExcel.php';
	require_once dirname(__FILE__) . '/../config.php';

	try{
		$link = new PDO("mysql:dbname=" . DB_DATABASE . ";host=" . DB_HOST . ";charset=utf8", DB_USER, DB_PASSWORD);
	}
	catch(PDOException $e){
		echo 'Connection failed: ' . $e->getMessage();
		error_log($e->getMessage());
		exit;
	}

	$objPHPExcel = new PHPExcel();

	$objReader = new PHPExcel_Reader_Excel2007();
	$objReader->setReadDataOnly(true);
	$objPHPExcel = $objReader->load($filepath);

	// Make database table if it does not exist
	if(!verifyDB($link)){
		echo "Making new database table: <em>" . DB_DATABASE_TABLE . "</em><br/>";
		makeDB($link);
	}
	echo "Clearing data from database<br/>";
	// Clear existing data in the db
	$link->exec("DELETE FROM `" . DB_DATABASE_TABLE . "`");
	echo "Resetting autoincrement value<br/>";
	// Reset ID autoincrementation
	$link->exec("ALTER TABLE `" . DB_DATABASE_TABLE . "` AUTO_INCREMENT = 1");

	$rowIterator = $objPHPExcel->getActiveSheet()->getRowIterator();

	$array_data = [];
	$column_keys = [];
	foreach($rowIterator as $row){
		$cellIterator = $row->getCellIterator();
		$cellIterator->setIterateOnlyExistingCells(false); // Loop all cells, even if it is not set
		if(1 == $row->getRowIndex()){
			foreach($cellIterator as $cell){
				array_push($column_keys, $cell->getValue());
			}
			continue;
		}

		$rowIndex = $row->getRowIndex() - 1;
		$array_data[$rowIndex] = [];

		foreach($cellIterator as $cell){
			$array_data[$rowIndex][$column_keys[PHPExcel_Cell::columnIndexFromString($cell->getColumn()) - 1]] = $cell->getValue();
		}
	}

	$mycol = [];
	$q = $link->prepare("SHOW COLUMNS FROM `" . DB_DATABASE_TABLE . "`");
	$q->execute();
	foreach($q->fetchAll(PDO::FETCH_ASSOC) as $existingColumn){
		$mycol[] = $existingColumn["Field"];
	}

	foreach($array_data as $k => $v){
		$values = [];
		$columns = [];

		foreach($v as $column => $cell){
			if($column === null || $column === ""){
				continue;
			}
			$column = (string) $column;
			if($cell != ""){
				$values[] = $cell;
				$columns[] = quoteIdentifier($column);
			}
			if(!in_array($column, $mycol, true)){
				echo "Adding column: " . htmlspecialchars($column) . " to database table.<br/>";
				$link->exec("ALTER TABLE `" . DB_DATABASE_TABLE . "` ADD " . quoteIdentifier($column) . " TEXT");
				$mycol[] = $column;
			}
		}
		if(count($columns) === 0){
			continue;
		}

		echo "Adding row $k of " . count($array_data) . "<br/>";
		$q = $link->prepare("INSERT INTO `" . DB_DATABASE_TABLE . "` (" . implode(", ", $columns) . ") VALUES ("
			. implode(", ", array_fill(0, count($values), "?")) . ")");
		$q->execute($values);
	}
	echo "Done!<br/>";
}

/**
 * @param PDO $pdo
 * @return array
 */
function getDatabaseTables($pdo){
	$p = $pdo->prepare("SHOW TABLES");
	$p->execute();
	$rows = $p->fetchAll(PDO::FETCH_ASSOC);
	$tables = [];
	foreach($rows as $r){
		$tables[] = array_values($r)[0];
	}

	return $tables;
}

function verifyDB($pdo){
	try{
		$tables = getDatabaseTables($pdo);

		return in_array(DB_DATABASE_TABLE, $tables, true);
	}
	catch(PDOException $e){
		echo "ERROR: " . $e->getMessage();
		throw $e;
	}
}

/**
 * @param PDO $pdo
 *
 */
function makeDB($pdo){
	$sql = "CREATE TABLE `" . DB_DATABASE_TABLE . "` (`ID` INT NOT NULL AUTO_INCREMENT , PRIMARY KEY (`ID`)) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci";
	$q = $pdo->prepare($sql);
	$q->execute();
}
