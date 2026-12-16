<?php

namespace Bcs\Backend;

use Contao\Backend;
use Contao\DataContainer;
use Contao\FormModel;
use Contao\Image;
use Contao\Input;
use Contao\MemberModel;
use Contao\MemberGroupModel;
use Contao\StringUtil;
use Contao\System;
use Bcs\Model\TestResult;

class TestResultBackend extends Backend
{

    public function saveCallback($varValue, DataContainer $dc) {
        
        /*
        // Get the Test IDs
        $group_ids = unserialize($varValue);
        
        // Loop through each ID, add to new array where the key is the title
        $sorted = [];
        foreach($group_ids as $id) {
            $member_group = MemberGroupModel::findBy(['id = ?'], [$id]);
            $sorted[$member_group->name] = $member_group->id;
        }

        // send back a serialized array of our sorted version of selected values.
        return serialize($sorted);
        */
        
        return $varValue;
    }
    
    // Get Members as options for a Select DCA field
    public function getMemberGroups(DataContainer $dc) { 

        $member_groups = array();

		$this->import('Database');
		$result = $this->Database->prepare("SELECT * FROM tl_member_group WHERE disable=0 ORDER BY name ASC")->execute();
		while($result->next())
		{
            // Add ti array with ID as the value and firstname lastname as the label
            $member_groups = $member_groups + array($result->id => $result->name);   
		}

		return $member_groups;
	}
    
    // Get Members as options for a Select DCA field
    public function getMembers(DataContainer $dc) { 

        $members = array();

		$this->import('Database');
		$result = $this->Database->prepare("SELECT * FROM tl_member WHERE disable=0 ORDER BY firstname ASC")->execute();
		while($result->next())
		{
            // Add ti array with ID as the value and firstname lastname as the label
            $members = $members + array($result->id => ($result->firstname . " " . $result->lastname));   
		}

		return $members;
	}

    // Get Tests as options for a Select DCA field
    public function getTests(DataContainer $dc) { 

        $tests = array();

		$this->import('Database');
		$result = $this->Database->prepare("SELECT * FROM tl_form WHERE formType='test' ORDER BY title ASC")->execute();
		while($result->next())
		{
            // Add ti array with ID as the value and firstname lastname as the label
            $tests = $tests + array($result->id => ($result->title));   
		}

		return $tests;
	}

    public function generateLabel($row, $label, $dc, $args)
    {
        // Clear out our current label
        $label = '';
        
        $label .= date('m/d/Y', (int) ($row['submission_date'] ?? 0)) . " - ";
        
        if($row['result_passed'] == 'no')
            $label .= "<span style='color: red; font-weight: 600;'>Failed</span> - ";
        else if($row['result_passed'] == 'yes')
            $label .= "<span style='color: green; font-weight: 600;'>Passed</span> - ";
            
        if($row['result_percentage'])
            $label .= "(" . $row['result_percentage'] . "%) - ";
        
        $test = FormModel::findBy('id', $row['test']);
        if($test && $test->title)
            $label .= $test->title . " - ";
        
        $member = MemberModel::findBy('id', $row['member']);
        if($member) {
            if($member->firstname)
                $label .= $member->firstname;
            if($member->lastname)
                $label .= " " . $member->lastname;
        }
        
        return $label;
    }
    
	public function toggleIcon($row, $href, $label, $title, $icon, $attributes)
	{
		if (!empty(Input::get('tid')))
		{
			$this->toggleVisibility(Input::get('tid'), (Input::get('state') == 1), (func_num_args() > 12 ? func_get_arg(12) : null));
			$this->redirect($this->getReferer());
		}

		$href .= '&amp;tid='.$row['id'].'&amp;state='.($row['published'] ? '' : 1);

		if (!$row['published'])
		{
			$icon = 'invisible.gif';
		}

		return '<a href="'.$this->addToUrl($href).'" title="'.StringUtil::specialchars($title).'"'.$attributes.'>'.Image::getHtml($icon, $label).'</a> ';
	}	
	

	public function toggleVisibility($intId, $blnVisible, ?DataContainer $dc = null)
	{
		// Trigger the save_callback
		$saveCallbacks = $GLOBALS['TL_DCA']['tl_test_result']['fields']['published']['save_callback'] ?? null;
		if (is_array($saveCallbacks))
		{
			foreach ($saveCallbacks as $callback)
			{
				if (is_array($callback))
				{
					$this->import($callback[0]);
					$blnVisible = $this->{$callback[0]}->{$callback[1]}($blnVisible, ($dc ?: $this));
				}
				elseif (is_callable($callback))
				{
					$blnVisible = $callback($blnVisible, ($dc ?: $this));
				}
			}
		}

		// Update the database
		$this->Database->prepare("UPDATE tl_test_result SET tstamp=". time() .", published='" . ($blnVisible ? 1 : '') . "' WHERE id=?")->execute($intId);
		//$this->log('A new version of record "tl_test_result.id='.$intId.'" has been created'.$this->getParentEntries('tl_listing', $intId), __METHOD__, TL_GENERAL);
	}
	
	public function exportButton($href, $label, $title, $class, $attributes)
    {
        // Check if export triggered
        if (Input::get('key') === 'export') {
            return $this->exportTestResults();
        }
		
        // Return button HTML
        return '<a href="'.$this->addToUrl('key=export').'" class="'.$class.'" title="'.($title).'"'.$attributes.'>'
            . ucfirst($label)
            . '</a>';
    }

    // Third party code, Mark St. Jean did not write this. I am not responsible for the quality of this function.
    // UPDATE - NOVEMBER 26, 2026 - Mark updated this filter to work with the Member Groups filter
    public function exportTestResults()
	{
	    
		$whereConditionFilter = '';
		if (!empty($_SESSION['_contao_be_attributes']['filter']['tl_test_result'])) {
			$filters = $_SESSION['_contao_be_attributes']['filter']['tl_test_result'];
			if (!empty($filters)) {
				$filterParts = [];

				foreach ($filters as $field => $value) {
				    $safeField = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $field);
				    if ($safeField === '') {
				        continue;
				    }
				    if($safeField == 'member_groups') {
				        $filterParts[] = $safeField . " LIKE '%\"" . addslashes((string) $value) . "\"%'";
				    } else if ($safeField != "limit" && ($value !== '' && $value !== null)) {
						$filterParts[] = $safeField . " = '" . addslashes((string) $value) . "'";
					}
				}
                
				if (!empty($filterParts)) {
					$whereConditionFilter = implode(' AND ', $filterParts);
				}
			}
		}

		$whereConditionSearch = '';
		if (!empty($_SESSION['_contao_be_attributes']['search']['tl_test_result'])) {
			$search  = $_SESSION['_contao_be_attributes']['search']['tl_test_result'] ?? [];
			if (!empty($search)) {
				$searchParts = [];

				if(isset($search['value']) && $search['value'] !== '' && $search['value'] !== null && !empty($search['field'])){
					$safeSearchField = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $search['field']);
					if ($safeSearchField !== '') {
						$searchParts[] = "tr." . $safeSearchField . " LIKE '%" . addslashes((string) $search['value']) . "%'";
					}
				}

				if (!empty($searchParts)) {
					// join with OR
					$whereConditionSearch = '(' . implode(' OR ', $searchParts) . ')';
				}
			}
		}
		
		$this->import('Database');
		$sql="SELECT tr.id,tr.submission_date,tr.start_date,(CAST(tr.submission_date AS UNSIGNED) - CAST(tr.start_date AS UNSIGNED)) as duration_seconds,tr.result_passed,tr.result_percentage,tr.result_total_correct,f.title,CONCAT(m.firstname,' ',m.lastname) as name FROM `tl_test_result` tr
			left JOIN tl_form f on tr.test=f.id
			left JOIN tl_member m on tr.member=m.id
			Where 1 ".($whereConditionFilter ? " AND ".$whereConditionFilter : "").($whereConditionSearch!='' ? " AND ".$whereConditionSearch : "")."
			ORDER BY `tr`.`id` DESC;";
		$testResults = $this->Database->prepare($sql)->execute()->fetchAllAssoc();

		if (empty($testResults)) {
			$csvContent='No test results found to export.';
			header('Content-Type: text/csv; charset=utf-8');
			header('Content-Disposition: attachment; filename="test_results_' . date('Ymd_His') . '.csv"');
			header('Pragma: no-cache');
			header('Expires: 0');

			echo $csvContent;
			exit;
		}

		// Build CSV headers dynamically from field names
		$csvContent = "\xEF\xBB\xBF";
		$arrHeaders = array();
		$arrHeaders[] = '"Screen name"';
		$arrHeaders[] = '"Entry title"';
		$arrHeaders[] = '"Start"';
		$arrHeaders[] = '"Finish"';
                $arrHeaders[] = '"Duration"';
		$arrHeaders[] = '"Percent"';
		$arrHeaders[] = '"Passed"';
		$arrHeaders[] = '"Failed"';
		$arrHeaders[] = '"Answered"';
		$arrHeaders[] = '"Status"';
		$csvContent .= implode(',', $arrHeaders) . "\n";

		// Build CSV rows
		foreach ($testResults as $row) {
            
            $durationStr = "";
            $durationSeconds = (int) ($row['duration_seconds'] ?? 0);
            if ($durationSeconds > 0 && (int) ($row['start_date'] ?? 0) > 0) {
                $minutes = floor($durationSeconds / 60);
                $seconds = $durationSeconds % 60;
                $durationStr = ($minutes > 0 ? $minutes . "m " : "") . $seconds . "s";
            }

            $startStr = ((int) ($row['start_date'] ?? 0) > 0) ? date('m/d/Y H:i:s', (int) $row['start_date']) : "";
            $finishStr = ((int) ($row['submission_date'] ?? 0) > 0) ? date('m/d/Y H:i:s', (int) $row['submission_date']) : "";
            
            $passed = ($row['result_passed'] == 'yes') ? 1 : 0;
            $failed = ($row['result_passed'] == 'no') ? 1 : 0;
            $status = 'Completed';
            
            // Map row to clean schema
            $cleanRow = [
                $row['name'],
                $row['title'],
                $startStr,
                $finishStr,
                $durationStr,
                $row['result_percentage'],
                $passed,
                $failed,
                $row['result_total_correct'],
                $status
            ];

			// Convert array values to CSV-safe format
			$escaped = array_map(function ($value) {
				$value = str_replace('"', '""', (string)$value); // escape quotes
				return '"' . $value . '"';
			}, $cleanRow);

			$csvContent .= implode(',', $escaped) . "\n";
		}

		// Send headers to trigger CSV download
		header('Content-Type: text/csv; charset=utf-8');
		header('Content-Disposition: attachment; filename="test_results_' . date('Ymd_His') . '.csv"');
		header('Pragma: no-cache');
		header('Expires: 0');

		echo $csvContent;
		exit;
	}


    public function applyCustomFilter(?DataContainer $dc = null)
	{
	    if (Input::post('FORM_SUBMIT') == 'tl_filters')
		{
		    $arrFilter = array();
		    $arrFilter[] = ["id<=?", 75058];
		    $GLOBALS['TL_DCA']['tl_test_result']['list']['sorting']['filter'] = $arrFilter;

		}
	}
    
}
