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
		if (!is_string($this->data) || $this->data === '') {
			echo "Error: ADIF File Does Not Contain Any QSOs";
			return 0;
		}

		$pos = stripos($this->data, "<EOH>");

		if ($pos === false) //did we find the end of headers?
		{
			$body_start = 0;
		} else {
			$header_str = substr($this->data, 0, $pos);
			$parsed_headers = $this->record_to_array($header_str);
			if (is_array($parsed_headers)) {
				foreach ($parsed_headers as $k => $v) {
					$this->headers[trim($k)] = $v;
				}
			}
			$body_start = $pos + 5; // iterate past <eoh>
		}

		if ($body_start >= strlen($this->data)) // is this the end of the file?
		{
			echo "Error: ADIF File Does Not Contain Any QSOs";
			return 0;
		}

		$this->datasplit = preg_split("/<eor>/i", substr($this->data, $body_start));
		$this->data = null; // Free raw file buffer now that records are split
		$this->currentarray = 0;
		$this->i = 0;
		return 1;
	}
	
	public function feed($input_data) //allows the parser to be fed a string
	{
		$input_data = $this->to_utf8($input_data);
		$pos = stripos($input_data, "<EOH>");
		if ($pos !== false) {
			$body = substr($input_data, $pos + 5);
		} else {
			$body = $input_data;
		}

		$this->data = null;
		$this->datasplit = preg_split("/<eor>/i", $body);
		$this->currentarray = 0;
	}
	
	public function load_from_file($fname) //allows the user to accept a filename as input
	{
		$raw = file_get_contents($fname);
		if ($raw === false) {
			$this->data = '';
			return;
		}
		$this->data = $this->to_utf8($raw);
	}

	// Many Windows loggers write ADIF in Windows-1252. Convert only the letters
	// that are not valid UTF-8, because a merged log can contain both.
	private function to_utf8($data)
	{
		if (!is_string($data) || $data === '' || mb_check_encoding($data, 'UTF-8')) {
			return $data;
		}

		return preg_replace_callback('/[\x80-\xFF]+/', function ($letters) {
			if (mb_check_encoding($letters[0], 'UTF-8')) {
				return $letters[0];
			}
			return mb_convert_encoding($letters[0], 'UTF-8', 'Windows-1252');
		}, $data);
	}

	// ADIF lengths are characters, but some loggers count bytes. With accented
	// letters a byte count is too long and reaches into the next field. Use the
	// byte length only if a new tag, or the end of the record, follows there.
	private function value_length($text, $len)
	{
		$chars_in_byte_slice = mb_strlen(mb_strcut($text, 0, $len, 'UTF-8'), 'UTF-8');
		if ($chars_in_byte_slice >= $len) {
			return $len;
		}

		$next_tag = '/^\s*(<[^<>:]+:\d+(:[^<>]*)?>|$)/';
		$surplus = mb_substr($text, $chars_in_byte_slice, $len - $chars_in_byte_slice, 'UTF-8');
		if (preg_match($next_tag, mb_substr($text, $chars_in_byte_slice, null, 'UTF-8'))
			&& (trim($surplus) === '' || !preg_match($next_tag, mb_substr($text, $len, null, 'UTF-8')))) {
			return $chars_in_byte_slice;
		}

		return $len;
	}
	
	// O(L) byte-indexed scanner with UTF-8 character length support for tag values
	public function record_to_array($record)
	{
		$return = array();
		$record_len = strlen($record);
		$pos = 0;

		while ($pos < $record_len) {
			$ch = $record[$pos];

			if ($ch === '#') {
				$nl = strpos($record, "\n", $pos);
				if ($nl === false) {
					break;
				}
				$pos = $nl + 1;
				continue;
			}

			if ($ch === '<') {
				$close = strpos($record, '>', $pos + 1);
				if ($close === false) {
					break;
				}

				$colon = strpos($record, ':', $pos + 1);
				if ($colon === false || $colon > $close) {
					$pos = $close + 1;
					continue;
				}

				$tag_name = substr($record, $pos + 1, $colon - $pos - 1);
				$colon2 = strpos($record, ':', $colon + 1);
				if ($colon2 !== false && $colon2 < $close) {
					$len_str = substr($record, $colon + 1, $colon2 - $colon - 1);
				} else {
					$len_str = substr($record, $colon + 1, $close - $colon - 1);
				}

				$len = (int) $len_str;
				$val_start = $close + 1;

				if ($len <= 0 || $val_start >= $record_len) {
					$value = '';
					$pos = $val_start;
				} else {
					$slice = substr($record, $val_start);
					$len = $this->value_length($slice, $len);
					$value = mb_substr($slice, 0, $len, 'UTF-8');
					$pos = $val_start + strlen($value);
				}

				$return[strtolower($tag_name)] = $value;
				continue;
			}

			$next_tag = strpos($record, '<', $pos + 1);
			$next_comment = strpos($record, '#', $pos + 1);
			if ($next_tag === false && $next_comment === false) {
				break;
			} elseif ($next_tag === false) {
				$pos = $next_comment;
			} elseif ($next_comment === false) {
				$pos = $next_tag;
			} else {
				$pos = ($next_tag < $next_comment) ? $next_tag : $next_comment;
			}
		}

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
