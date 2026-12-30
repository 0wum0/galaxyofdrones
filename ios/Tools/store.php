<?php

/*
 * Collects what App Store Connect needs from the game: the names in all
 * languages and the pictures of the achievements. See store.py.
 */

$root = dirname(__DIR__, 2);
$folder = dirname(__DIR__).'/build/store';
$languages = ['en' => 'en-US', 'de' => 'de-DE', 'tr' => 'tr', 'es' => 'es-ES', 'fr' => 'fr-FR', 'pl' => 'pl'];
$points = [5, 15, 35];
// Bronze, silver and gold.
$colors = [[205, 127, 50], [200, 212, 224], [255, 200, 60]];
$texts = array_map(fn ($language) => include "{$root}/resources/lang/{$language}/messages.php", array_combine(array_keys($languages), array_keys($languages)));

is_dir($folder) || mkdir($folder, 0777, true);

/**
 * Draw a ring and one star for each tier around the picture of the game.
 */
function picture($source, $file, array $color, $tier)
{
    $source = imagecreatefromjpeg($source);
    [$width, $height] = [imagesx($source), imagesy($source)];
    $size = min($width, $height);
    $image = imagecreatetruecolor(1024, 1024);
    imagecopyresampled($image, $source, 0, 0, intdiv($width - $size, 2), intdiv($height - $size, 2), 1024, 1024, $size, $size);
    $color = imagecolorallocate($image, ...$color);
    $border = imagecolorallocate($image, 6, 12, 26);

    for ($i = 0; $i < 44; ++$i) {
        imagearc($image, 512, 512, 1010 - $i, 1010 - $i, 0, 360, $color);
        imagearc($image, 512, 513, 1010 - $i, 1010 - $i, 0, 360, $color);
    }

    for ($star = 0; $star < $tier; ++$star) {
        $x = 512 + ($star - ($tier - 1) / 2) * 150;
        $y = 850 + ($tier === 3 && $star === 1 ? 14 : 0);

        foreach ([[78, $border], [62, $color]] as [$radius, $fill]) {
            $corners = [];

            for ($i = 0; $i < 10; ++$i) {
                $distance = $i % 2 ? $radius * 0.45 : $radius;
                $corners[] = $x + $distance * sin($i * M_PI / 5);
                $corners[] = $y - $distance * cos($i * M_PI / 5);
            }

            imagefilledpolygon($image, $corners, $fill);
        }
    }

    imagejpeg(imagescale($image, 512, 512), $file, 90);
}

preg_match_all(
    "/'(\w+)' => \['fa-[\w-]+', \[([\d, ]+)\]\]/",
    file_get_contents("{$root}/app/Game/AchievementManager.php"),
    $types,
    PREG_SET_ORDER
);
$achievements = [];

foreach ($types as [, $type, $targets]) {
    foreach (explode(', ', $targets) as $i => $target) {
        $name = "{$type}.".($i + 1);
        picture("{$root}/public/images/art/achievement-{$type}.jpg", "{$folder}/{$name}.jpg", $colors[$i], $i + 1);

        $achievements[] = ['id' => "galaxy.{$name}", 'points' => $points[$i], 'image' => "{$name}.jpg", 'texts' => array_map(function ($text) use ($type, $target, $i) {
            $text = $text['achievement']['types'][$type];

            return ['name' => $text['titles'][$i + 1], 'description' => "{$text['name']}: ".number_format((int) $target, 0, '', ' ')];
        }, array_combine($languages, $texts))];
    }
}

// The same packs as in the shop of the website.
$config = file_get_contents("{$root}/config/game.php");
$products = [];

foreach ($texts['en']['shop']['packs'] as $pack => $name) {
    preg_match("/'{$pack}_solarion' => (\d+)/", $config, $solarion);
    preg_match("/'{$pack}_price' => ([\d.]+)/", $config, $price);

    $products[] = ['id' => "solarion_{$pack}", 'name' => $name, 'price' => $price[1], 'texts' => array_map(
        fn ($text) => ['name' => mb_substr($text['shop']['packs'][$pack], 0, 30), 'description' => "{$solarion[1]} Solarion"],
        array_combine($languages, $texts)
    )];
}

$names = [
    'experience' => ['Experience', 'Erfahrung', 'Deneyim', 'Experiencia', 'Expérience', 'Doświadczenie'],
    'won_battles' => ['Won battles', 'Gewonnene Schlachten', 'Kazanılan savaşlar', 'Batallas ganadas', 'Batailles gagnées', 'Wygrane bitwy'],
    'planets' => ['Planets', 'Planeten', 'Gezegenler', 'Planetas', 'Planètes', 'Planety'],
];
$boards = array_map(
    fn ($board, $names) => ['id' => "galaxy.board.{$board}", 'texts' => array_combine($languages, $names)],
    array_keys($names),
    $names
);

file_put_contents("{$folder}/store.json", json_encode(compact('achievements', 'boards', 'products'), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
echo count($achievements), ' achievements, ', count($boards), ' leaderboards, ', count($products), " products\n";
