<?php
// AIzaSyDCwwVUuAdS5A8IGv5qzPrudMslxMsxkTE

$api_key = 'AIzaSyC0hzloAMbGYAmCLhRYxoiEhJ70mq0xoO8';
$ch = curl_init("https://www.googleapis.com/youtube/v3/videos?part=snippet&chart=mostPopular&key=".$api_key);

curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "GET");
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, 0 );
curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0 );
curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1 );

$result = curl_exec($ch);
$response = json_decode($result);

echo "<pre>";
print_r($response);

?>
