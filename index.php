<?php

include("./connect_inc.php");
$url = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http')
     . '://'
     . $_SERVER['HTTP_HOST']
     . $_SERVER['REQUEST_URI'];

  $endreq_session = "`hash` = '".$_GET['session']."'";

// choix de session
$req_sess="SELECT * FROM `sessions` WHERE ".$endreq_session." LIMIT 1";

$res_sess = mysqli_query($con, $req_sess);
$row_sess = mysqli_fetch_assoc($res_sess);

$req_sess_list="SELECT * FROM `sessions` ";

$res_sess_list = mysqli_query($con, $req_sess_list);
while($row_sess_list = mysqli_fetch_assoc($res_sess_list))
{
  $list_playlists .= "<tr><th>
  <a href='./index.php?session=".$row_sess_list['hash']."'>".$row_sess_list['nom']."</a></th><th>&nbsp;</th><th><a class='ui-btn ui-shadow ui-corner-all ui-icon-delete ui-btn-icon-notext ui-btn-b ui-btn-inline' href='tr_del_session.php?id=".$row_sess_list['id']."&session=".$_GET['session']."' target='_self'>".$row_sess_list['id']."</a></th></tr>";
}

$endreq = "WHERE `fk_session` = '".$row_sess['id']."' ";
if((is_numeric($_POST['id']))||(is_numeric($_GET['id'])))
{
  $id = $_GET['id'];
  if(!is_numeric($_GET['id']))
  {
    $id  = $_POST['id'];
  }
  $endreq .= "AND `id` = '".$id."'";
}
elseif($_GET["playlast"]=="1")
{
  $endreq .= "ORDER BY id DESC";
}
else {
  $endreq .= "ORDER BY RAND()";
}

$req="SELECT * FROM `playlist` ".$endreq." LIMIT 1";

$res = mysqli_query($con, $req);
$row = mysqli_fetch_assoc($res);

$req_l="SELECT * FROM `playlist` WHERE `fk_session` = '".$row_sess['id']."' ORDER BY `id` DESC";

$res_l = mysqli_query($con, $req_l);
$str_l ="";
$k=0;
while($row_l = mysqli_fetch_assoc($res_l))
{
  $k++;
  $duree_m = floor($row_l['duree']/60);
  $duree_s = $row_l['duree'] - ($duree_m*60);
  $titre = $row_l['title'];
  $str_list .= "<tr><td style='text-align:center;width:90%' >
  <form target='_self' method='POST' action='index.php?session=".$_GET['session']."'>
      <input type='submit' data-icon='carat-r' style='height:80%;font-size:15px;width:200px;' value='".$titre." | ".$duree_m.":".$duree_s."'>
      <input type='hidden' name='id' value='".$row_l['id']."'>
  </form></td>";
  $str_list .= "<td style='text-align:center;width:10%;vertical-align:middle;' ><a class='ui-btn ui-shadow ui-corner-all ui-icon-delete ui-btn-icon-notext ui-btn-b' href='tr_del_playlist.php?id=".$row_l['id']."&session=".$_GET['session']."' target='_self'>".$row_l['id']."</a></td>";

  $str_list .= "</tr>";

  $str_list_light .= '<li><a target="_self" href="./index.php?session='.$_GET['session'].'&id='.$row_l['id'].'">'.$titre.'<span class="ui-li-count">'.$duree_m.':'.$duree_s.'</span></a></li>';
}


 ?>
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Strict//EN"
        "http://www.w3.org/TR/xhtml1/DTD/xhtml1-strict.dtd">
<html xmlns="http://www.w3.org/1999/xhtml">

<head>

  <script type="text/javascript">
        function RedirectionJavascript(){
          document.location.href="./index.php?session=<?=$_GET['session']?>";
        }
     </script>
   <meta name="viewport" content="width=device-width, initial-scale=1">
     <link rel="stylesheet" href="http://fonts.googleapis.com/css?family=Open+Sans:300,400,700">
   <link rel="stylesheet" href="./jquery/css/themes/default/jquery.mobile-1.4.5.min.css">
   <link rel="stylesheet" href="./jquery/_assets/css/jqm-demos.css">
   <script src="./jquery/js/jquery.js"></script>
   <script src="./jquery/_assets/js/index.js"></script>
   <script src="./jquery/js/jquery.mobile-1.4.5.min.js"></script>
   <style>



   </style>
  </head>
  <?php if($k>0){ ?>
  <body onLoad="setTimeout('RedirectionJavascript()', <?=$row['duree']?>000)">
  <?php } ?>
  <?php if(!empty($str_list)){
    ?>
  <iframe id="ytplayer" type="text/html" width="100%" height="350"
    src="https://www.youtube.com/embed/<?=$row['yt_code']?>?autoplay=1&origin=http://example.com"
    frameborder="1"></iframe>
  <?php }?>
&nbsp;&nbsp;<a href="./index.php?session=<?=$_GET['session']?>" target='_self' class="ui-btn ui-corner-all ui-shadow ui-btn-inline ui-icon-refresh ui-btn-icon-left ui-btn-b" data-transition="pop">AUTRE</a>
<a href="./index_play.php?session=<?=$_GET['session']?>&adm=<?=$_GET['adm']?>" target='_self' class="ui-btn ui-corner-all ui-shadow ui-btn-inline ui-icon-eye ui-btn-icon-left ui-btn" data-transition="pop">&nbsp;</a>
    <a href="#popup_titres" data-rel="popup" data-position-to="window" class="ui-btn ui-corner-all ui-shadow ui-btn-inline ui-icon-plus ui-btn-icon-left ui-btn-a" data-transition="pop">&nbsp;</a>
    <div data-role="popup" id="popup_titres" data-theme="a" class="ui-corner-all">

            <div style="padding:10px 20px;">
                <h3>Entrer un nouveau lien</h3>
                <form target='_self' action="./play_tr.php" method="POST">
                 <input class="in" type="text" name="url" placeholder="https://www.youtube.com/watch?v=IwOfCgkyEj0">
                 <input class="in" type="hidden" name="session" value="<?=$_GET['session']?>"><br/>
                 <input class="ui-btn ui-corner-all ui-shadow ui-btn-b ui-btn-icon-left ui-icon-check" type="submit" value="GO">
              </form>
            </div>


    </div>

    <?php if($_GET['adm'] == "1"){?>
    <a href="#popup_session" data-rel="popup" data-position-to="window" class="ui-btn ui-corner-all ui-shadow ui-btn-inline ui-icon-bullets ui-btn-icon-left ui-btn-a" data-transition="pop">Créer une playlist</a>
    <div data-role="popup" id="popup_session" data-theme="a" class="ui-corner-all">

            <div style="padding:10px 20px;">
                <h3>Créer une nouvelle playlist</h3>
                <form target='_self' action="./tr_session.php" method="POST">
                 <input class="in" type="text" name="nom" placeholder="le nom de la session">
                  <br/><br/>
                  <label for="slider2"><b>Playlist publique ?</b></label>
                  <select name="public" id="slider2" data-role="slider">
                      <option value="0">Non</option>
                      <option value="1">Oui</option>
                  </select>
                  <input type="hidden" value="<?=$_GET['session']?>" name="session">
                 <input class="ui-btn ui-corner-all ui-shadow ui-btn-b ui-btn-icon-left ui-icon-check" type="submit" value="Je crée ma playlist">
              </form>
            </div>


    </div>

    <a href="#popup_session_list" data-rel="popup" data-position-to="window" class="ui-btn ui-corner-all ui-shadow ui-btn-inline ui-icon-bullets ui-btn-icon-left ui-btn-a" data-transition="pop">Playlists</a>
    <div data-role="popup" id="popup_session_list" data-theme="a" class="ui-corner-all">

            <div style="padding:10px 20px;">


              <ul>
                  <table id="table-custom-3" class="ui-body-d ui-shadow " data-column-btn-theme="b" width="100%" >
                <?=$list_playlists?>
                </table>
              </ul>
            </div>


    </div>
  <?php }
else{

?>
<a target="_self" href="<?=$url?>&adm=1"  data-rel="popup" data-position-to="window" class="ui-btn ui-corner-all ui-shadow ui-btn-inline ui-icon-gear ui-btn-icon-left ui-btn-a" data-transition="pop">&nbsp;</a>

<?php
}
   ?>

<div>
<?php if($_GET['adm'] != "1"){?>
  <ul data-role="listview" data-filter="true" data-filter-placeholder="Search ..." data-inset="true">
    <?=$str_list_light?>
</ul>
<?php }
else{?>
      <table data-role="table" id="table-custom-2" data-mode="reflow" class="ui-responsive table-stripe" data-filter="true" >
        <thead>
          <tr>

          </tr>
        </thead>
        <tbody>
          <?=$str_list?>
        </tbody>
</table>
<?php }?>
</div>
</body>
</html>
