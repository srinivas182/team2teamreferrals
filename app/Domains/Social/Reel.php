<?php

declare(strict_types=1);

namespace App\Domains\Social;

use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * A 12-second vertical reel (1080×1920, 30 fps, H.264 with a silent AAC track) for Instagram Reels and YouTube
 * Shorts, built from the story artwork's layers: the background fades in, the title rises, each team's card slides
 * in from the right in turn, then the call to action. One ffmpeg run; no frame-by-frame drawing.
 */
final class Reel
{
    /** Length in seconds (tests shorten it). */
    public static int $seconds = 12;

    public static function available(): bool
    {
        return PostArt::available() && (new ExecutableFinder)->find('ffmpeg') !== null;
    }

    /**
     * @param  array<string, mixed>  $art  the post's artwork data (see PostArt::layers)
     * @return string the MP4 bytes
     */
    public static function render(array $art): string
    {
        $layers = PostArt::layers('story', $art);
        $dir = sys_get_temp_dir().'/t2t-reel-'.bin2hex(random_bytes(6));
        mkdir($dir);
        try {
            $files = [];
            $put = function (string $name, string $svg) use ($dir, &$files): string {
                $path = "{$dir}/{$name}.png";
                file_put_contents($path, PostArt::png($svg));
                $files[] = $path;

                return $path;
            };
            $put('bg', $layers['bg']);
            $put('title', $layers['title']);
            foreach ($layers['items'] as $i => $svg) {
                $put("item{$i}", $svg);
            }
            $put('cta', $layers['cta']);

            $t = self::$seconds;
            $args = ['ffmpeg', '-y', '-loglevel', 'error'];
            foreach ($files as $f) {
                array_push($args, '-loop', '1', '-framerate', '30', '-t', (string) $t, '-i', $f);
            }
            array_push($args, '-f', 'lavfi', '-t', (string) $t, '-i', 'anullsrc=channel_layout=stereo:sample_rate=44100');

            // When each layer arrives (seconds) and how it moves: title rises, cards slide in from the right.
            $chain = '[0:v]format=yuv420p,fade=t=in:st=0:d=0.6[v0]';
            $prev = 'v0';
            $starts = [0.5];
            foreach (array_keys($layers['items']) as $i) {
                $starts[] = 1.5 + $i * 0.6;
            }
            $starts[] = 1.5 + count($layers['items']) * 0.6 + 0.5;
            foreach (array_slice($files, 1) as $n => $f) {
                $idx = $n + 1;
                $st = $starts[$n] ?? 1.0;
                $slide = $n === 0 ? ['0', "if(lt(t,{$st}),60,max(0,60-(t-{$st})*120))"]
                    : ($idx === count($files) - 1 ? ['0', "if(lt(t,{$st}),40,max(0,40-(t-{$st})*80))"]
                        : ["if(lt(t,{$st}),160,max(0,160-(t-{$st})*400))", '0']);
                $chain .= ";[{$idx}:v]format=rgba,fade=t=in:st={$st}:d=0.45:alpha=1[l{$idx}]"
                    .";[{$prev}][l{$idx}]overlay=x='{$slide[0]}':y='{$slide[1]}':eval=frame[v{$idx}]";
                $prev = "v{$idx}";
            }
            $chain .= ";[{$prev}]fade=t=out:st=".($t - 0.6).':d=0.6,format=yuv420p[out]';
            $audio = count($files);
            $out = "{$dir}/reel.mp4";
            array_push($args, '-filter_complex', $chain, '-map', '[out]', '-map', "{$audio}:a",
                '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '20', '-pix_fmt', 'yuv420p', '-r', '30',
                '-c:a', 'aac', '-b:a', '128k', '-shortest', '-movflags', '+faststart', $out);
            (new Process($args))->setTimeout(240)->mustRun();

            return (string) file_get_contents($out);
        } finally {
            foreach (glob("{$dir}/*") ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($dir);
        }
    }
}
