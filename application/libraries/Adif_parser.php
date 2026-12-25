<?php
/*
   Copyright 2011 Jason Harris KJ4IWX

   Licensed under the Apache License, Version 2.0 (the "License");
   you may not use this file except in compliance with the License.
   You may obtain a copy of the License at

       http://www.apache.org/licenses/LICENSE-2.0

   Unless required by applicable law or agreed to in writing, software
   distributed under the License is distributed on an "AS IS" BASIS,
   WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
   See the License for the specific language governing permissions and
   limitations under the License.
*/

class ADIF_Parser
{

	var $data; //the adif data
    var $datasplit; // one entry is one QSO in the array
    var $currentarray = 0; // current place in the array
	var $i = 0; //the iterator
	var $headers = array();
	
	public function initialize() //this function locates the <EOH>
	{

		$pos = mb_stripos(mb_strtoupper($this->data, "UTF-8"), "<EOH>", 0, "UTF-8");

		$in_tag = false;
		$tag = "";
		$value_length = "";
		$value = "";

		if($pos == false) //did we find the end of headers?
		{
			// Just skip if we did not find (optional) headers
			$pos = 0;
			goto noheaders;
		};
			
		while($this->i < $pos)
		{
			//skip comments
			if(mb_substr($this->data, $this->i, 1, "UTF-8") == "#")
			{
				while($this->i < $pos)
				{
					if(mb_substr($this->data, $this->i, 1, "UTF-8") == "\n")
					{
						break;
					}
				
					$this->i++;
				}
			}else{
				//find the beginning of a tag
				if(mb_substr($this->data, $this->i, 1, "UTF-8") == "<")
				{
					$this->i++;
					//record the key
					while($this->i < $pos && mb_substr($this->data, $this->i, 1, "UTF-8") != ':')
					{
						$tag = $tag.mb_substr($this->data, $this->i, 1, "UTF-8");
						$this->i++;
					}
					
					$this->i++; //iterate past the :
					
					//find out how long the value is
					
					while($this->i < $pos && mb_substr($this->data, $this->i, 1, "UTF-8") != '>')
					{
						$value_length = $value_length.mb_substr($this->data, $this->i, 1, "UTF-8");
						$this->i++;
					}
					
					$this->i++; //iterate past the >
					
					$len = (int)$value_length;
					//copy the value into the buffer

					if ($this->i + $len > $pos) {
						$len = $len - ($this->i + $len - $pos);
					}
					$value = mb_substr($this->data, $this->i, $len, "UTF-8");
					$this->i = $this->i + $len;

					$this->headers[mb_strtolower(trim($tag), "UTF-8")] = $value; //convert it to lowercase and trim it in case of \r
					//clear all of our variables
					$tag = "";
					$value_length = "";
					$value = "";
					
				}
			}

			$this->i++;
			
		};

		
		$this->i = $pos+5; //iterate past the <eoh>

		// Skip to here in case we did not find headers
		noheaders:
		if($this->i >= mb_strlen($this->data, "UTF-8")) //is this the end of the file?
		{
			echo "Error: ADIF File Does Not Contain Any QSOs";
			return 0;
		};

        $this->datasplit = preg_split("/<eor>/i", mb_substr($this->data, $this->i, NULL, "UTF-8"));
		$this->currentarray = 0;
		return 1;
	}
	
	public function feed($input_data) //allows the parser to be fed a string
	{
		
		if (strpos($input_data, "<EOH>") !== false) {
			$arr=explode("<EOH>",$input_data);
			$newstring = $arr[1];
			$this->data = $newstring;
		} else {
			$this->data = $input_data;
		}

        $this->datasplit = preg_split("/<eor>/i", mb_substr($this->data, $this->i, NULL, "UTF-8"));
	}
	
	public function load_from_file($fname) //allows the user to accept a filename as input
	{
		$this->data = $this->to_utf8(file_get_contents($fname));
	}

	// Many Windows loggers write their ADIF files in Windows-1252. Convert the letters that
	// are not valid UTF-8 one by one, a log merged from several programs can hold both.
	private function to_utf8($data)
	{
		if (mb_check_encoding($data, "UTF-8")) {
			return $data;
		}

		return preg_replace_callback('/[\x80-\xFF]+/', function ($letters) {
			if (mb_check_encoding($letters[0], "UTF-8")) {
				return $letters[0];
			}
			return mb_convert_encoding($letters[0], "UTF-8", "Windows-1252");
		}, $data);
	}
	
	// The length of a field is given in characters, but some loggers (fldigi for example) count
	// bytes. With accented letters that is too long and reaches into the next field. Use the
	// bytes only if a new tag (or the end of the record) follows them and not the characters.
	private function value_length($text, $len)
	{
		$bytes = mb_strlen(mb_strcut($text, 0, $len, "UTF-8"), "UTF-8");
		if ($bytes >= $len) {
			return $len;
		}

		$next_tag = '/^\s*(<[^<>:]+:\d+(:[^<>]*)?>|$)/';
		$surplus = mb_substr($text, $bytes, $len - $bytes, "UTF-8");
		if (preg_match($next_tag, mb_substr($text, $bytes, NULL, "UTF-8"))
			&& (trim($surplus) === '' || !preg_match($next_tag, mb_substr($text, $len, NULL, "UTF-8")))) {
			return $bytes;
		}

		return $len;
	}
	
	//the following function does the processing of the array into its key and value pairs
	public function record_to_array($record)
	{
		$return = array();
		for($a = 0; $a < mb_strlen($record, "UTF-8"); $a++)
		{
			if(mb_substr($record, $a, 1, "UTF-8") == '<') //find the start of the tag
			{
				$tag_name = "";
				$value = "";
				$len_str = "";
				$len = 0;
				$a++; //go past the <
				while(mb_substr($record, $a, 1, "UTF-8") != ':') //get the tag
				{
					$tag_name = $tag_name.mb_substr($record, $a, 1, "UTF-8"); //append this char to the tag name
					$a++;
					// Prevent iterating $a past record length
					if ($a == mb_strlen($record, "UTF-8")) {
						return;
					}
				};
				$a++; //iterate past the colon
				while(mb_substr($record, $a, 1, "UTF-8") != '>' && mb_substr($record, $a, 1, "UTF-8") != ':')
				{
					$len_str = $len_str.mb_substr($record, $a, 1, "UTF-8");
					$a++;
				};
				if(mb_substr($record, $a, 1, "UTF-8") == ':')
				{
					while(mb_substr($record, $a, 1, "UTF-8") != '>')
					{
						$a++;
					};
				};
				$len = (int)$len_str;
				$a++;

				$len = $this->value_length(mb_substr($record, $a, NULL, "UTF-8"), $len);
				$value = mb_substr($record, $a, $len, "UTF-8");
				$a = $a + $len - 1;
				$return[mb_strtolower($tag_name, "UTF-8")] = $value;
			};
			//skip comments
			if(mb_substr($record, $a, 1, "UTF-8") == "#")
			{
				while($a < mb_strlen($record, "UTF-8"))
				{
					if(mb_substr($record, $a, 1, "UTF-8") == "\n")
					{
						break;
					}
					$a++;
				}
			}
		};
		return $return;
	}
	
	//finds the next record in the file
	public function get_record()
	{
		// Skip incomplete records (for example a QSO with no CALL) instead of
		// treating the first bad record as end-of-file. Callers stop on the
		// empty array, so aborting here dropped every later QSO in the ADIF.
		while ($this->currentarray < count($this->datasplit)) {
			$chunk = $this->datasplit[$this->currentarray++];
			if (!mb_stristr($chunk, "<CALL:", false, "UTF-8")) {
				continue;
			}

			$record = $this->record_to_array($chunk);
			if (!is_array($record) || empty($record['call'])) {
				continue;
			}

			return $record;
		}

		return array();
 	}
	
	public function get_header($key)
	{
		if(array_key_exists(mb_strtolower($key, "UTF-8"), $this->headers))
		{
			return $this->headers[mb_strtolower($key, "UTF-8")];
		}else{
			return NULL;
		}
	}
	
}
?>
