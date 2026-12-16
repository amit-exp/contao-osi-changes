<?php
	
	use Dompdf\Dompdf;
    use Dompdf\Options;
    
	session_start();
	require_once $_SERVER['DOCUMENT_ROOT'] . '/../vendor/autoload.php';

	// Load our database connection information from a txt file on the root of the server, for safety
	$serializedData = file_get_contents($_SERVER['DOCUMENT_ROOT'] . '/../db.txt');
	$db_info = unserialize($serializedData);
    
    // Connect to database using our privately hidden information
    $dbHost = $db_info[3] ?? 'localhost';
    try {
        $dbh = new mysqli($dbHost, $db_info[0], $db_info[1], $db_info[2]);
    } catch (\mysqli_sql_exception $e) {
        if ($dbHost === 'localhost') {
            $dbh = new mysqli('127.0.0.1', $db_info[0], $db_info[1], $db_info[2]);
        } else {
            throw $e;
        }
    }
    if ($dbh->connect_error) {
        die("Connection failed: " . $dbh->connect_error);
    }
    
	/********************/
	/* INITALIZE STUFFS */
	/********************/
	
    $options = new Options();
    //$options->set("defaultFont", "Helvetica");
    $options->set("defaultFont", "Times-Roman");
    $options->set("isRemoteEnabled", true);
    $options->setChroot('/');
	$dompdf = new Dompdf($options);
	$context = stream_context_create([ 
    	'ssl' => [ 
    		'verify_peer' => FALSE, 
    		'verify_peer_name' => FALSE,
    		'allow_self_signed'=> TRUE 
    	] 
    ]);
    $dompdf->setHttpContext($context);
	
	/*****************************/
	/* MANUALLY PASSED IN STUFFS */
	/*****************************/

	$test_result_id = (int) ($_POST['result_id'] ?? 0);
    
    /*****************************/
	/* DATABASE STUFFS */
	/*****************************/
    
    $test_result = [];
    $test = [];
    $member = [];
    
    // Get our Test Result database info and store in $test_result
    $test_result_query =  "SELECT * FROM tl_test_result WHERE id='".$test_result_id."'";
    $test_result_db = $dbh->query($test_result_query);
    if($test_result_db) {
        while($result = $test_result_db->fetch_assoc()) {
            $test_result['test'] = $result['test'];
            $test_result['member'] = $result['member'];
            $test_result['result_percentage'] = $result['result_percentage'];
            $test_result['submission_date'] = $result['submission_date'];
        }
    }
    
    // Get our Test database info and store in $test
    $test_query =  "SELECT * FROM tl_form WHERE id='".(int) ($test_result['test'] ?? 0)."'";
    $test_db = $dbh->query($test_query);
    if($test_db) {
        while($result = $test_db->fetch_assoc()) {
            $test['title'] = $result['title'];
        }
    }
    
    // Get our Member database info and store in $member
    $member_query =  "SELECT * FROM tl_member WHERE id='".(int) ($test_result['member'] ?? 0)."'";
    $member_db = $dbh->query($member_query);
    if($member_db) {
        while($result = $member_db->fetch_assoc()) {
            $member['name'] = $result['firstname'] . " " . $result['lastname'];
        }
    }

	/*******************/
	/* TEMPLATE STUFFS */
	/*******************/
  	
    // Load our HTML template
    $html = file_get_contents('../templates/certificate.html', true);
    
    preg_match_all('/\{{2}(.*?)\}{2}/is', $html, $tags);
    foreach($tags[0] as $tag) {
        
        // Remove brackets from our tag
        $cleanTag = str_replace("{{","",$tag);
        $cleanTag = str_replace("}}","",$cleanTag);
        
	    $explodedTag = explode("::", $cleanTag);
	    
	    // Do different things based on the first part of our tag
	    switch($explodedTag[0]) {
		    
		    // If the first part of our exploded tag is "product" we are looking for an attribute
		    case 'member':
		        switch($explodedTag[1]) {
		            case 'name':
		                $html = str_replace($tag, (string) ($member['name'] ?? ''), $html);
		                break;
		        }
		    break;
		    
		    case 'test':
		        switch($explodedTag[1]) {
		            case 'title':
		                $html = str_replace($tag, (string) ($test['title'] ?? ''), $html);
		                break;
		        }
		    break;
		    
		    case 'result':
		        switch($explodedTag[1]) {
		            case 'id':
		                $html = str_replace($tag, (string) $test_result_id, $html);
		                break;
		            case 'submission_date':
		                $html = str_replace($tag, !empty($test_result['submission_date']) ? date('F j, Y', (int) $test_result['submission_date']) : '', $html);
		                break;
		        }
		    break;
		    
		    case 'server':
		        switch($explodedTag[1]) {
		            case 'root':
		                $html = str_replace($tag, (string) ($_SERVER["DOCUMENT_ROOT"] ?? ''), $html);
		                break;
		        }
		    break;

	    }
        
    }
    
    /***********************/
	/* GENERATE PDF STUFFS */
	/***********************/
	
    // Load our HTML into dompdf
	$dompdf->loadHtml($html);
	
	// Set our paper size and orientation
	$dompdf->setPaper('A4', 'landscape');
	
	// Render our PDF using the loaded HTML
	$dompdf->render();
	
	// Output the generated PDF to Browser
	$dompdf->stream("certificate.pdf");

?>
