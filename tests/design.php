<?php
/** Friends-SNCMS · © Andreas Holzer · @WebCrew · Net-Twin.de. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
$directory = sys_get_temp_dir().'/friends-design-'.bin2hex(random_bytes(6));
mkdir($directory);
putenv('FRIENDS_CONFIG='.$directory.'/config.php');
require dirname(__DIR__).'/app/bootstrap.php';
use Friends\{App,Db,Design,Packages};
$config = ['dsn'=>'sqlite:'.$directory.'/test.sqlite'];
$db = new Db($config); $db->migrate();
foreach (['secret'=>bin2hex(random_bytes(32)),'theme'=>'friends','schema_version'=>'3'] as $key=>$value) $db->query('INSERT INTO f_settings(name,value) VALUES (?,?)',[$key,$value]);
file_put_contents(FRIENDS_CONFIG,'<?php return '.var_export($config,true).';');
foreach (['admin','member'] as $role) $db->query('INSERT INTO f_users(username,email,password,name,bio,role,created_at) VALUES (?,?,?,?,?,?,?)',[$role,$role.'@example.test','unused',$role,'',$role,'2020-01-01']);
$_SESSION = ['user_id'=>1,'locale'=>'en','installation'=>hash('sha256',(string)$db->value("SELECT value FROM f_settings WHERE name='secret'"))];
$_GET = ['r'=>'admin','section'=>'design']; $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$count = 0;
$check = static function(bool $ok,string $label) use (&$count): void { if (!$ok) throw new RuntimeException('FAIL '.$label); ++$count; echo 'PASS '.$label."\n"; };
$denied = static function(callable $fn,string $label) use ($check): void { try { $fn(); } catch (DomainException) { $check(true,$label); return; } $check(false,$label); };
$app = new App(); $design = new Design($app);
$post = ['design_theme'=>'friends','design_enabled'=>'1','colors'=>$design->defaults()['palettes'],'design_font'=>'serif','design_mode'=>'dark','design_radius'=>'8'];
try {
    $check($design->css()==='','untouched bundled theme keeps original CSS');
    $_POST = $post; $_POST['colors']['dark']['accent'] = '#ffcc88';
    $app->act('design_save');
    $check(str_contains($design->css(),'--accent:#ffcc88;') && $design->values()['font']==='serif','colors and heading font persist');
    $check((new Design(new App()))->values()['palettes']['dark']['accent']==='#ffcc88','saved settings survive a new request');
    $app->saveSetting('theme','ember');
    $check(!str_contains($design->css(),'#ffcc88'),'theme changes isolate custom settings');
    $denied(fn()=>$design->save(),'stale form cannot change a newly activated theme');
    $app->saveSetting('theme','friends');
    foreach (['red','#fff','#112233;display:none','url(https://tracker.test)','</style>', ['#112233']] as $bad) {
        $_POST = $post; $_POST['colors']['dark']['accent'] = $bad;
        $before = $app->setting('design.friends');
        $denied(fn()=>$design->save(),'invalid or injectable color refused');
        $check($app->setting('design.friends')===$before,'invalid settings cannot partially overwrite saved data');
    }
    $_POST = $post; $_POST['design_font'] = 'url(https://tracker.test)';
    $denied(fn()=>$design->save(),'external fonts cannot be injected');
    $_POST = $post; unset($_POST['design_enabled']); $design->save();
    $check($design->css()==='','customization can be disabled without rewriting theme files');
    $check($design->values(true)['font']==='serif','disabled custom settings remain available in the editor');
    $_POST = $post; $design->save();
    $hash = hash_file('sha256',FRIENDS_ROOT.'/themes/friends/manifest.json');
    $design->save(true);
    $check($design->css()==='' && $hash===hash_file('sha256',FRIENDS_ROOT.'/themes/friends/manifest.json'),'reset restores defaults and leaves package untouched');
    $_SESSION['user_id'] = 2; $member = new App(); $_POST = $post;
    foreach (['design_save','design_reset'] as $action) $denied(fn()=>$member->act($action),'members cannot '.$action);
    $_SESSION['user_id'] = null; $guest = new App(); $denied(fn()=>(new Design($guest))->save(),'guests cannot change design');
    $theme = ['id'=>'artwork-test','type'=>'themes','api'=>1,'name'=>'Artwork','version'=>'1.0.0','author'=>'Test','design'=>['mode'=>'dark','palettes'=>['dark'=>['accent'=>'#ffeedd']]]];
    $image = imagecreatetruecolor(12,12); ob_start(); imagepng($image); $png = ob_get_clean(); imagedestroy($image);
    $archive = static function(array $files) use ($directory): string { $path=$directory.'/'.bin2hex(random_bytes(6)).'.zip'; $zip=new ZipArchive(); $zip->open($path,ZipArchive::CREATE); foreach ($files as $name=>$body) $zip->addFromString($name,$body); $zip->close(); return $path; };
    $files = ['manifest.json'=>json_encode($theme),'style.css'=>':root{--accent:#ffeedd}','artwork.png'=>$png.'<?php unsafe(); ?>'];
    $package = Packages::inspect($archive($files),'themes');
    $check(!str_contains($package['files']['artwork.png']['bytes'],'unsafe'),'theme image decoded and re-encoded to strip appended content');
    $files['artwork.png'] = '<svg onload="alert(1)"/>'; $denied(fn()=>Packages::inspect($archive($files),'themes'),'fake PNG/active SVG refused');
    $files['artwork.png'] = $png; $files['logo.png']=$png; $denied(fn()=>Packages::inspect($archive($files),'themes'),'arbitrary additional asset paths refused');
    unset($files['logo.png']); $theme['design']['font']=['bad']; $files['manifest.json']=json_encode($theme);
    $denied(fn()=>Packages::inspect($archive($files),'themes'),'malformed design manifest refused');
    $_SESSION['user_id']=1;
    foreach (['en','de'] as $locale) {
        $_SESSION['locale']=$locale; $screen=new App(); $data=(new ReflectionMethod($screen,'data'))->invoke($screen);
        ob_start(); $screen->view('admin',$data); $html=ob_get_clean();
        $check(str_contains($html,'data-design-form') && str_contains($html,'name="csrf"') && !str_contains($html,'design_color_'),'localized admin design panel renders with CSRF');
    }
    $app->saveSetting('design.friends',json_encode(['logo_light'=>'../../outside.png']));
    $check($design->logo('logo_light')===null,'stored logo traversal is never served');
    echo "\n$count design checks passed.\n";
} finally {
    unset($db,$app,$design,$member,$guest,$screen); gc_collect_cycles();
    foreach (glob($directory.'/*') as $path) if(is_file($path)) @unlink($path);
    @rmdir($directory);
}
