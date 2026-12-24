<?php

class Database {

	// Function to the database and tables and fill them with the default data
	function create_database($data)
	{
		// Connect to the database
		$mysqli = new mysqli($data['hostname'],$data['username'],$data['password'],'');

		// Check for errors
		if(mysqli_connect_errno())
			return false;

		$db_name = str_replace('`', '``', $data['database']);
		$mysqli->query('CREATE DATABASE IF NOT EXISTS `'.$db_name.'`');

		// Close the connection
		$mysqli->close();

		return true;
	}

	// Function to create the tables and fill them with the default data
	function create_tables($data)
	{
		// Connect to the database
		$mysqli = new mysqli($data['hostname'],$data['username'],$data['password'],$data['database']);

		// Check for errors
		if(mysqli_connect_errno())
			return false;

		$query = file_get_contents(__DIR__.'/../assets/install.sql');
		if ($query === false || $query === '') {
			$mysqli->close();
			return false;
		}

		// mysqli::multi_query() returns after the first statement. Drain every
		// remaining result so later tables, including users, exist before the
		// installer redirects and the first request starts migrations.
		try {
			if (!$mysqli->multi_query($query)) {
				$mysqli->close();
				return false;
			}

			do {
				if ($result = $mysqli->store_result()) {
					$result->free();
				}
				if ($mysqli->errno) {
					$mysqli->close();
					return false;
				}
			} while ($mysqli->more_results() && $mysqli->next_result());

			if ($mysqli->errno) {
				$mysqli->close();
				return false;
			}

			$users = $mysqli->query("SHOW TABLES LIKE 'users'");
			$ok = $users && $users->num_rows > 0;
			$mysqli->close();
			return $ok;
		} catch (Throwable $e) {
			$mysqli->close();
			return false;
		}
	}
}
