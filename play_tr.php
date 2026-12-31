<?php
include("./connect_inc.php");
$str_upl=$_POST['url'];
//echo $str_upl;

// choix de session
$req_sess="SELECT * FROM `sessions` WHERE `hash` = '".$_POST['session']."' LIMIT 1";

$res_sess = mysqli_query($con, $req_sess);
$row_sess = mysqli_fetch_assoc($res_sess);

// cas lien de partage
if(strstr($str_upl, ".be/"))
{
  $raw_code = explode("?",$str_upl);
  $code = explode(".be/",$raw_code[0]);
  $code = $code[1];
  //echo "url raccourci";
}

// cas url brute
if(strstr($str_upl, "www.youtube.com/watch"))
{
  $raw_code = explode("watch?v=", $str_upl);
  $code = substr($raw_code['1'], 0, 11);
  //echo "url complet";
}

// récupération du titre
/*
$handle = fopen("$str_upl", "rb");
if (FALSE === $handle) {
  //  exit("Failed to open stream to URL");
    echo "FAIL";
}

$contents = '';

while (!feof($handle)) {
    $contents .= fread($handle, 181920);
}
//echo $contents;
fclose($handle);
$raw_ttl = explode('title" content="', $contents);
$ttl = $raw_ttl['1'];
$ttl_def = explode('"', $ttl);
echo $str_upl."ZZ".$ttl_def["0"]."AZAZAZ";
print_r($ttl_def["0"]);
echo $str_upl."ZZ".$ttl_def["0"];
echo "ZZ";*/
$opts = array('http'=>array('header'=>"User-Agent: xxx"));
$context = stream_context_create($opts);
$file = file_get_contents('https://www.googleapis.com/youtube/v3/videos?id='.$code.'&part=contentDetails&part=snippet&key=AIzaSyC0hzloAMbGYAmCLhRYxoiEhJ70mq0xoO8', false, $context);
  $arr_data = json_decode($file, true);
//  echo $file ;
  $duration=$arr_data['items']['0']['contentDetails']['duration'];
  $title = $arr_data['items']['0']['snippet']['title']." | ".$arr_data['items']['0']['snippet']['tags']['0']." | ".$arr_data['items']['0']['snippet']['tags']['1'];
//  echo $duration;
  $duree_raw = substr($duration, 2, -1);
//  echo $duree_raw;
  $duree = explode("M",$duree_raw);
  //echo " ".$duree['0']." M ".$duree['1']." S ";
  $duree_def = ($duree['0']*60)+($duree['1']);
//  echo $duree_def;

$req_ins = "INSERT INTO `playlist`(`title`, `yt_code`, `duree`, `fk_session`) VALUES ('".addslashes($title)."','".$code."','".$duree_def."', '".$row_sess['id']."')";
mysqli_query($con, $req_ins);
//echo "XX".$req_ins;
//echo $_SERVER['HTTP_REFERER'])."playlast=1";

header("Location:".$_SERVER['HTTP_REFERER']."&playlast=1");
?>
