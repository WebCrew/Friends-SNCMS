<?php
/** Friends-SNCMS · © Andreas Holzer · @WebCrew · Net-Twin.de. */
declare(strict_types=1);
namespace Friends;

use DomainException;

final class Design
{
    public const TOKENS = ['bg','surface','ink','muted','line','accent','on-accent','soft','hero','hero-ink','hero-line','avatar','nav','nav-ink','link','button','on-button'];
    public const FONTS = ['system'=>"'Segoe UI',Arial,sans-serif",'serif'=>"Georgia,'Times New Roman',serif",'mono'=>"Consolas,'Courier New',monospace"];

    private array $themes;

    public function __construct(private App $app)
    {
        $this->themes = $app->extensions->discover('themes');
    }

    public function theme(): string
    {
        $id = $this->app->setting('theme','friends');
        return isset($this->themes[$id]) && $this->app->setting('theme.'.$id,'1') === '1' ? $id : 'friends';
    }

    public function defaults(): array
    {
        $light = array_combine(array_slice(self::TOKENS,0,12), ['#f3f5f9','#ffffff','#23334c','#66758b','#e3e8f0','#245bc1','#ffffff','#e9effb','#e4edfc','#213f71','#d7e3f9','#e6edfa']);
        $dark = array_combine(array_slice(self::TOKENS,0,12), ['#131923','#1b2432','#e5ecf8','#9aa9bf','#2e3a4e','#8db5ff','#132b52','#263854','#243955','#d6e5ff','#334c70','#2a3d5a']);
        if ($this->theme() === 'ember') {
            $light = array_replace($light, ['accent'=>'#a74617','soft'=>'#fcf0e7','hero'=>'#f7e5d8','hero-ink'=>'#753b20','hero-line'=>'#ecd7c7','avatar'=>'#f7e9db']);
            $dark = array_replace($dark, ['accent'=>'#f2ac77','on-accent'=>'#46200e','soft'=>'#453025','hero'=>'#483125','hero-ink'=>'#f5dbc7','hero-line'=>'#654534','avatar'=>'#4a3528']);
        }
        $manifest = $this->themes[$this->theme()] ?? [];
        foreach (['light','dark'] as $mode) {
            $palette = $mode === 'light' ? $light : $dark;
            foreach (self::TOKENS as $key) {
                $value = $manifest['design']['palettes'][$mode][$key] ?? null;
                if (self::color($value)) $palette[$key] = strtolower($value);
            }
            $palette += ['nav'=>$palette['surface'],'nav-ink'=>$palette['ink'],'link'=>$palette['accent'],'button'=>$palette['accent'],'on-button'=>$palette['on-accent']];
            $palettes[$mode] = $palette;
        }
        $font = $manifest['design']['font'] ?? 'system';
        $mode = $manifest['design']['mode'] ?? 'system';
        $radius = $manifest['design']['radius'] ?? '14';
        return ['palettes'=>$palettes,'font'=>isset(self::FONTS[$font]) ? $font : 'system',
            'mode'=>in_array($mode,['system','light','dark'],true) ? $mode : 'system',
            'radius'=>in_array((string)$radius,['8','14','20'],true) ? (string)$radius : '14'];
    }

    private static function color(mixed $value): bool
    {
        return is_string($value) && preg_match('/^#[a-f0-9]{6}$/iD',$value) === 1;
    }

    public static function validateManifest(array $manifest): void
    {
        if (!array_key_exists('design',$manifest)) return;
        $design = $manifest['design'];
        if (!is_array($design)) throw new DomainException('Invalid design defaults.');
        foreach (['font'=>array_keys(self::FONTS),'mode'=>['system','light','dark'],'radius'=>['8','14','20']] as $key=>$allowed) {
            if (isset($design[$key]) && !in_array($design[$key],$allowed,true)) throw new DomainException('Invalid design option.');
        }
        if (isset($design['palettes'])) {
            if (!is_array($design['palettes'])) throw new DomainException('Invalid palettes.');
            foreach ($design['palettes'] as $mode=>$colors) {
                if (!in_array($mode,['light','dark'],true) || !is_array($colors)) throw new DomainException('Invalid palette.');
                foreach ($colors as $key=>$color) if (!in_array($key,self::TOKENS,true) || !self::color($color)) throw new DomainException('Invalid palette color.');
            }
        }
    }

    public function saved(): array
    {
        $saved = json_decode($this->app->setting('design.'.$this->theme(),'{}'),true);
        return is_array($saved) ? $saved : [];
    }

    public function values(bool $includeDisabled = false): array
    {
        $values = $this->defaults();
        $saved = $this->saved();
        if (empty($saved['enabled']) && !$includeDisabled) return $values;
        foreach (['light','dark'] as $mode) foreach (self::TOKENS as $key) {
            $color = $saved['palettes'][$mode][$key] ?? null;
            if (self::color($color)) $values['palettes'][$mode][$key] = $color;
        }
        foreach (['font'=>array_keys(self::FONTS),'mode'=>['system','light','dark'],'radius'=>['8','14','20']] as $key=>$allowed) {
            if (in_array($saved[$key] ?? null,$allowed,true)) $values[$key] = $saved[$key];
        }
        return $values;
    }

    public function save(bool $reset = false): void
    {
        $app = $this->app;
        $app->needAdmin();
        // An old open form must never overwrite a newly activated theme's settings.
        if ($app->text('design_theme',40) !== $this->theme()) throw new DomainException($app->t('design_changed'));
        if ($reset) { $app->saveSetting('design.'.$this->theme(),'{}'); return; }
        $data = ['enabled'=>isset($_POST['design_enabled']),'palettes'=>[]];
        $defaults = $this->defaults();
        foreach (['light','dark'] as $mode) foreach (self::TOKENS as $key) {
            $color = $_POST['colors'][$mode][$key] ?? null;
            if (!self::color($color)) throw new DomainException($app->t('design_invalid'));
            if (strtolower($color) !== $defaults['palettes'][$mode][$key]) $data['palettes'][$mode][$key] = strtolower($color);
        }
        foreach (['font'=>array_keys(self::FONTS),'mode'=>['system','light','dark'],'radius'=>['8','14','20']] as $key=>$allowed) {
            $value = $_POST['design_'.$key] ?? null;
            if (!in_array($value,$allowed,true)) throw new DomainException($app->t('design_invalid'));
            $data[$key] = $value;
        }
        $old = $this->saved();
        $created = [];
        try {
            foreach (['logo_light','logo_dark'] as $slot) {
                if ($this->logo($slot)) $data[$slot] = $old[$slot];
                if (isset($_POST['remove_'.$slot])) unset($data[$slot]);
                $file = $_FILES[$slot] ?? [];
                if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
                if (($file['error'] ?? -1) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '') || filesize($file['tmp_name']) > 1048576) throw new DomainException($app->t('upload_error'));
                $image = Media::image(file_get_contents($file['tmp_name']));
                if (strlen($image['data']) > 1048576) throw new DomainException($app->t('upload_error'));
                $dir = dirname(FRIENDS_CONFIG).'/design';
                if (!is_dir($dir) && !mkdir($dir,0700,true)) throw new DomainException($app->t('upload_error'));
                $name = bin2hex(random_bytes(16)).'.png';
                $created[] = $dir.'/'.$name;
                if (file_put_contents($dir.'/'.$name,$image['data'],LOCK_EX) !== strlen($image['data'])) throw new DomainException($app->t('upload_error'));
                $data[$slot] = $name;
            }
            $app->saveSetting('design.'.$this->theme(),json_encode($data,JSON_THROW_ON_ERROR));
        } catch (\Throwable $error) {
            foreach ($created as $path) if (is_file($path)) unlink($path);
            throw $error;
        }
    }

    public function logo(string $slot): ?string
    {
        $name = $this->saved()[$slot] ?? null;
        return is_string($name) && preg_match('/^[a-f0-9]{32}\.png$/D',$name) && is_file(dirname(FRIENDS_CONFIG).'/design/'.$name) ? $name : null;
    }

    public function artwork(): bool
    {
        return is_file(FRIENDS_ROOT.'/themes/'.$this->theme().'/artwork.png');
    }

    public function serveAsset(): void
    {
        $slot = $_GET['slot'] ?? '';
        $path = null;
        if ($slot === 'artwork' && $this->artwork()) $path = FRIENDS_ROOT.'/themes/'.$this->theme().'/artwork.png';
        elseif (in_array($slot,['logo_light','logo_dark'],true) && ($name = $this->logo($slot))) $path = dirname(FRIENDS_CONFIG).'/design/'.$name;
        if (!$path || is_link($path)) { http_response_code(404); return; }
        header('Content-Type: image/png');
        header('X-Content-Type-Options: nosniff');
        readfile($path);
    }

    public function css(): string
    {
        $saved = $this->saved();
        $manifest = $this->themes[$this->theme()] ?? [];
        // Legacy CSS-only packages remain untouched until the administrator opts in.
        if (empty($saved['enabled']) && !isset($manifest['design'])) return '';
        $values = $this->values();
        $block = static function(string $mode) use ($values): string {
            $css = 'color-scheme:'.$mode.';';
            foreach ($values['palettes'][$mode] as $key=>$value) $css .= '--'.$key.':'.$value.';';
            return $css;
        };
        $light = $block('light'); $dark = $block('dark');
        return 'html:root[data-palette]{'.$light.'--heading-font:'.self::FONTS[$values['font']].';--card-radius:'.$values['radius'].'px;}'
            .'html:root[data-palette][data-mode=light]{'.$light.'}html:root[data-palette][data-mode=dark]{'.$dark.'}'
            .'@media(prefers-color-scheme:dark){html:root[data-palette]:not([data-mode]){'.$dark.'}}';
    }
}
