<?php declare(strict_types=1);
namespace Utilities;
use DOMDocument;

class Strings
{
    public function is_empty(string $string): bool
    {
        return (!empty($string) && !ctype_space($string) && mb_strlen(trim($string)) > 0 ? false : true);
    }

    public function convert(string $string): string
    {
        return trim(stripslashes(htmlspecialchars($string)));
    }

    /**
     * Permit only web, email and internal links in user-created HTML.
     * Never allow executable URL schemes such as javascript: or data:.
     */
    public function is_safe_href(string $href): bool
    {
        $href = trim($href);
        if ($href === '' || preg_match('/[\x00-\x20\x7F]/', $href)) {
            return false;
        }

        if (str_starts_with($href, '#') || str_starts_with($href, '?')) {
            return true;
        }

        if (str_starts_with($href, '/') && !str_starts_with($href, '//') && !str_starts_with($href, '/\\')) {
            return true;
        }

        $parts = parse_url($href);
        if (!is_array($parts) || !isset($parts['scheme'])) {
            return false;
        }

        $scheme = strtolower($parts['scheme']);
        if (in_array($scheme, ['http', 'https'], true)) {
            return !empty($parts['host']);
        }

        return $scheme === 'mailto' && !empty($parts['path']);
    }

    /**
     * Convert only locally uploaded media URLs to safe paths.
     * Reject arbitrary hosts, query strings, traversal and nested folders.
     */
    public function get_local_upload_path(string $url): ?string
    {
        if (str_starts_with($url, '/uploads/')) {
            $path = $url;
        } elseif (defined('BASE_URL') && str_starts_with($url, rtrim(BASE_URL, '/').'/uploads/')) {
            $path = substr($url, strlen(rtrim(BASE_URL, '/')));
        } else {
            return null;
        }
        if (str_contains($path, '..')
            || !preg_match('~^/uploads/[A-Za-z0-9_-][A-Za-z0-9._-]*\.(?:jpe?g|png|gif|mp3|mp4)$~Di', $path)) {
            return null;
        }
        return $path;
    }

    public function random_string(int $length): string
    {
        $characters = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $charactersLength = strlen($characters);
        $randomString = '';
        for ($i = 0; $i < $length; $i++) {
            $randomString .= $characters[random_int(0, $charactersLength - 1)];
        }
        return $randomString;
    }

    public function check_srcs_of_media(string $postID, string $content): string
    {
        $media_srcs = $this->get_imgs_video_src($content);
        $not_exists = [];
        foreach ($media_srcs as $media_src) {
            $localPath = $this->get_local_upload_path($media_src);
            if ($localPath === null || !is_file($_SERVER['DOCUMENT_ROOT'].'/Web/public'.$localPath)) {
                $not_exists[] = $media_src;
            }
        }
        $html_content = strip_tags($content, ["p", "h1", "h2", "h3", "h4", "h5", "h6", "img", "video", "span", "a", "b", "i", "u", "br", "iframe", "audio"]);
        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->loadHTML(mb_convert_encoding($html_content, 'HTML-ENTITIES', "UTF-8"));
        $dom->preserveWhiteSpace = false;
        $dom->formatOutput = true;
        // Check previously stored HTML too; strip executable attributes on output.
        foreach(iterator_to_array($dom->getElementsByTagName('*')) as $element){
            foreach(iterator_to_array($element->attributes) as $attr){
                $name = strtolower($attr->nodeName);
                if(str_starts_with($name, 'on') || $name === 'srcdoc'
                    || ($name === 'href' && !$this->is_safe_href($attr->nodeValue))
                    || ($element->nodeName === 'iframe' && $name === 'src')){
                    $element->removeAttribute($attr->nodeName);
                }
            }
        }
        foreach($dom->getElementsByTagName('img') as $img){
            if($img->hasAttributes()){
                $img->setAttribute('loading', 'lazy');
                foreach($img->attributes as $attr){
                    if($attr->nodeName == 'src'){
                        if(in_array($attr->nodeValue, $not_exists)){
                            $attr->nodeValue = '/static/images/image_corrupted.png';
                        }else if(($localPath = $this->get_local_upload_path($attr->nodeValue)) !== null){
                            // Never fetch our own website over HTTP just to inspect an image.
                            $imagePath = $_SERVER['DOCUMENT_ROOT'].'/Web/public'.$localPath;
                            $dimensions = @getimagesize($imagePath);
                            if ($dimensions !== false && $dimensions[0] > 0 && $dimensions[1] > 0) {
                                $img->setAttribute('width', '540');
                                $img->setAttribute('height', (string) round(540 * $dimensions[1] / $dimensions[0]));
                                $gradient = ["linear-gradient(132deg, #3b1e89, #f793ff)", "linear-gradient(132deg, #1e8982, #93ffcd)", "linear-gradient(132deg, #891e1e, #ff9393)", "linear-gradient(132deg, #1e4b89, #93d2ff)"];
                                $img->setAttribute('style', 'background: '.$gradient[array_rand($gradient)]);
                                if (strtolower(pathinfo($localPath, PATHINFO_EXTENSION)) !== 'gif') {
                                    $img->setAttribute('src', rtrim(BASE_URL, '/').$localPath.'/w800-compressed.jpeg');
                                }
                            }
                        }
                    }
                }
            }else{
                $img->parentNode->removeChild($img);
            }
        }
        foreach($dom->getElementsByTagName('iframe') as $iframe){
            if($iframe->hasAttributes()){
                foreach($iframe->attributes as $attr){
                    if($attr->nodeName == 'data-originalsrc'){
                        $original_source = $attr->nodeValue;
                        $whitelist_websites = ["www.youtube.com", "youtube.com", "soundcloud.com"];
                        if(parse_url($original_source, PHP_URL_SCHEME) === 'https'
                            && in_array(parse_url($original_source, PHP_URL_HOST), $whitelist_websites, true)){
                            $iframe->setAttribute("loading", "lazy");
                            if(parse_url($original_source)['host'] == 'soundcloud.com' || parse_url($original_source)['host'] == 'www.soundcloud.com'){
                                $iframe->setAttribute("src", "https://w.soundcloud.com/player/?url=".$original_source."&auto_play=false&hide_related=false&show_comments=true&show_user=true&show_reposts=false&show_teaser=true&visual=true");
                            }else{
                                $iframe->setAttribute("src", preg_replace("/\s*[a-zA-Z\/\/:\.]*youtube.com\/watch\?v=([a-zA-Z0-9\-_]+)([a-zA-Z0-9\/\*\-\_\?\&\;\%\=\.]*)/i","https://www.youtube.com/embed/$1",$original_source));
                            }
                        }else{
                            $iframe->parentNode->removeChild($iframe);
                        }
                    }
                }
            }else{
                $iframe->parentNode->removeChild($iframe);
            }
        }
        foreach($dom->getElementsByTagName('video') as $video){
            if($video->hasAttributes()){
                foreach($video->attributes as $attr){
                    if($attr->nodeName == 'src' && in_array($attr->nodeValue, $not_exists)){
                        $attr->nodeValue = '/static/images/video_corrupted.mp4';
                    }
                }
            }else{
                $video->parentNode->removeChild($video);
            }
        }
        foreach(iterator_to_array($dom->getElementsByTagName('audio')) as $audio){
            if (!$audio->hasAttribute('src')
                || $this->get_local_upload_path($audio->getAttribute('src')) === null) {
                $audio->parentNode->removeChild($audio);
            }
        }
        $result_html = (!empty($html_content) ? preg_replace('~<(?:!DOCTYPE|/?(?:html|body))[^>]*>\s*~i', '', $dom->saveHTML($dom->documentElement)) : "");
        if(count($not_exists) > 0 && $postID != ''){
            $GLOBALS['db']->query("UPDATE zhabs SET zhabContent = ? WHERE zhabURLID = ?", $result_html, $postID);
        }
        return $result_html;
    }

    public function get_imgs_video_src(string $html_content): array
    {
        $html_content = strip_tags($html_content, ['img', 'video', 'audio']);
        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->loadHTML(mb_convert_encoding($html_content, 'HTML-ENTITIES', "UTF-8"));
        $dom->preserveWhiteSpace = false;
        $dom->formatOutput = true;
        $srcs = [];
        foreach($dom->getElementsByTagName('img') as $img){
            if($img->hasAttributes()){
                foreach($img->attributes as $attr){
                    if($attr->nodeName == 'src'){
                        array_push($srcs, $attr->nodeValue);
                    }
                }
            }
        }
        foreach($dom->getElementsByTagName('video') as $video){
            if($video->hasAttributes()){
                foreach($video->attributes as $attr){
                    if($attr->nodeName == 'src'){
                        array_push($srcs, $attr->nodeValue);
                    }
                }
            }
        }
        foreach($dom->getElementsByTagName('audio') as $audio){
            if($audio->hasAttributes()){
                foreach($audio->attributes as $attr){
                    if($attr->nodeName == 'src'){
                        array_push($srcs, $attr->nodeValue);
                    }
                }
            }
        }
        return $srcs;
    }

    public function get_closest_color(string $hex): int
    {
        $hex = str_replace('#', '', $hex);

        $c_r = hexdec(substr($hex, 0, 2));
        $c_g = hexdec(substr($hex, 2, 2));
        $c_b = hexdec(substr($hex, 4, 2));

        return intval((($c_r * 299) + ($c_g * 587) + ($c_b * 114)) / 1000);
    }

    public function get_img_src(string $html_content): string
    {
        $html_content = strip_tags($html_content, ['img', 'video']);
        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->loadHTML(mb_convert_encoding($html_content, 'HTML-ENTITIES', "UTF-8"));
        $dom->preserveWhiteSpace = false;
        $dom->formatOutput = true;
        $img = $dom->getElementsByTagName('img')[0];
        if($img && $img->hasAttributes()){
            foreach($img->attributes as $attr){
                if($attr->nodeName == 'src'){
                    return ($this->get_local_upload_path($attr->nodeValue) !== null ? $attr->nodeValue : '');
                }
            }
        }else{
            return "";
        }
    }
    
    public function prepare_post_text(string $string): string
    {
        $string = strip_tags($string, ['p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'b', 'i', 'u', 'a', 'strong', 'span', 'img', 'video', 'iframe', 'audio']);
        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->loadHTML(mb_convert_encoding($string, 'HTML-ENTITIES', "UTF-8"));
        $dom->preserveWhiteSpace = false;
        $dom->formatOutput = true;
        if(count($dom->getElementsByTagName('img')) > 15 || count($dom->getElementsByTagName('video')) > 10 || count($dom->getElementsByTagName('iframe')) > 10 || count($dom->getElementsByTagName('audio')) > 10){
            die();
        }
        foreach($dom->getElementsByTagName('i') as $element){
            if($element->hasAttributes()){
                $element->remove();
            }
        }
        foreach(iterator_to_array($dom->getElementsByTagName('*')) as $element){
            $trimmed_value = trim($element->nodeValue);
            $childCount = $element->childNodes->length;
            if (($childCount === 0 && !in_array($element->nodeName, ['img', 'video', 'iframe', 'audio'], true))
                || ($childCount === 1 && $element->firstChild->nodeName === '#text' && empty($trimmed_value))) {
                $element->parentNode->removeChild($element);
            }else if($element->nodeName == 'iframe'){
                if($element->hasAttributes()){
                    $original_source = '';
                    foreach(iterator_to_array($element->attributes) as $attr){
                        $name = $attr->nodeName;
                        $value = $attr->nodeValue;
                        if($name == 'data-originalsrc'){
                            $original_source = $value;
                        }
                    }
                    while($element->attributes->length){
                        $element->removeAttribute($element->attributes->item(0)->name);
                    }
                    $whitelist_websites = ["www.soundcloud.com", "soundcloud.com", "www.youtube.com", "youtube.com"];
                    if(parse_url($original_source, PHP_URL_SCHEME) === 'https'
                            && in_array(parse_url($original_source, PHP_URL_HOST), $whitelist_websites, true)){
                        $element->setAttribute("data-originalsrc", $original_source);
                        $element->setAttribute("allowfullscreen", "true");
                    }else{
                        $element->parentNode->removeChild($element);
                    }
                }else{
                    $element->parentNode->removeChild($element);
                }
            }else if($element->nodeName == 'audio'){
                if($element->hasAttributes()){
                    $attrs = ["src" => "", "data-cover" => "", "data-name" => ""];
                    foreach(iterator_to_array($element->attributes) as $attr){
                        $name = $attr->nodeName;
                        $value = $attr->nodeValue;
                        if(in_array($name, ["src", "data-cover", "data-name"])){
                            $attrs[$name] = $value;
                        }
                    }
                    while($element->attributes->length){
                        $element->removeAttribute($element->attributes->item(0)->name);
                    }
                    foreach($attrs as $attr => $value){
                        if($attr == 'data-cover' || $attr == 'src'){        
                            if(str_starts_with($value, "/uploads/") && file_exists($_SERVER['DOCUMENT_ROOT']."/Web/public$value")){
                                $element->setAttribute($attr, substr(BASE_URL, 0, -1).$value);
                            }else if(!str_starts_with($value, "/uploads/") && $attr == 'data-cover'){
                                $element->setAttribute($attr, "");
                            }else{
                                $element->parentNode->removeChild($element);
                            }
                        }else if($attr == 'data-name'){
                            if($this->is_empty($value) && mb_strlen($value) <= 72){
                                $element->parentNode->removeChild($element);
                            }else{
                                $value = $this->convert($value);
                                $element->setAttribute($attr, $value);
                            }
                        }
                    }
                }else{
                    $element->parentNode->removeChild($element);
                }
            }else{
                if($element->hasAttributes()){
                    foreach(iterator_to_array($element->attributes) as $attr){
                        $name = $attr->nodeName;
                        $value = $attr->nodeValue;
                        if($name == 'data-ignore'){
                            $element->parentNode->removeChild($element);
                        }else{
                            if(!in_array($name, ["class", "href", "src", "style"])){
                                $element->removeAttribute($name);
                            }
                            if($name == "class" && !in_array($value, ["content_quote", "content_dialogue"])){
                                $element->removeAttribute($name);
                            }
                            if($name == "href" && !$this->is_safe_href($value)){
                                $element->removeAttribute($name);
                            }
                            if($name == "style"){
                                $value = preg_replace('/\s+/','',$value);
                                if($value != 'color:rgb(0,0,0);' && $value != 'color:rgb(255,66,66);' && $value != 'color:rgb(255,136,0);' && $value != 'color:rgb(255,247,0);' && $value != 'color:rgb(0,159,0);' && $value != 'color:rgb(0,157,255);' && $value != 'color:rgb(0,38,255);' && $value != 'color:rgb(153,0,255);'){
                                    $element->removeAttribute($name);
                                }
                            }
                            if($name == "src"){
                                if (in_array($element->nodeName, ['img', 'video'], true)
                                    && $this->get_local_upload_path($value) !== null) {
                                    $element->setAttribute('src', rtrim(BASE_URL, '/').$this->get_local_upload_path($value));
                                } else {
                                    $element->removeAttribute($name);
                                }
                            }
                        }
                    }
                }
                $element->removeAttribute("contenteditable");
            }
        }
        return (!empty($string) ? preg_replace('~<(?:!DOCTYPE|/?(?:html|body))[^>]*>\s*~i', '', $dom->saveHTML($dom->documentElement)) : "");
    }
}
