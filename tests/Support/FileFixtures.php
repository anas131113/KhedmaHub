<?php

namespace App\Tests\Support;

/**
 * Upload fixtures, generated at runtime into var/test/fixtures, so no payload file (PHP shell,
 * HTML page) is ever stored in the repository. The EXIF samples are real files: see
 * tests/Fixtures/exif-orientation.
 */
final class FileFixtures
{
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';
    private const JPEG = '/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=';
    private const WEBP = 'UklGRhoAAABXRUJQVlA4TA0AAAAvAAAAEAcQERGIiP4HAA==';
    private const GIF = 'R0lGODlhAQABAIAAAP///wAAACH5BAEAAAAALAAAAAABAAEAAAICRAEAOw==';
    private const PDF = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n2 0 obj\n<< /Type /Pages /Kids [] /Count 0 >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";

    public const PHP_PAYLOAD = "<?php echo 'PWNED'; system(\$_GET['c'] ?? 'whoami'); ?>";

    public static function exifSample(string $name): string
    {
        return \dirname(__DIR__).'/Fixtures/exif-orientation/'.$name;
    }

    public static function png(): string
    {
        return self::file('ok.png', fn () => base64_decode(self::PNG));
    }

    public static function jpeg(): string
    {
        return self::file('ok.jpg', fn () => base64_decode(self::JPEG));
    }

    public static function webp(): string
    {
        return self::file('ok.webp', fn () => base64_decode(self::WEBP));
    }

    public static function gif(): string
    {
        return self::file('ok.gif', fn () => base64_decode(self::GIF));
    }

    public static function pdf(): string
    {
        return self::file('ok.pdf', fn () => self::PDF);
    }

    public static function phpScript(): string
    {
        return self::file('shell.php.txt', fn () => self::PHP_PAYLOAD."\n");
    }

    public static function html(): string
    {
        return self::file('page.html.txt', fn () => "<html><body><script>alert(document.cookie)</script></body></html>\n");
    }

    /** A valid PNG with PHP code appended: passes every image check. */
    public static function pngPolyglot(): string
    {
        return self::file('polyglot.png', fn () => base64_decode(self::PNG).self::PHP_PAYLOAD);
    }

    /** A valid JPEG with PHP code in a COM (comment) segment right after the SOI marker. */
    public static function jpegWithCommentPayload(): string
    {
        return self::file('comment.jpg', function () {
            $jpeg = base64_decode(self::JPEG);

            return substr($jpeg, 0, 2)."\xFF\xFE".pack('n', \strlen(self::PHP_PAYLOAD) + 2).self::PHP_PAYLOAD.substr($jpeg, 2);
        });
    }

    public static function empty(): string
    {
        return self::file('empty.png', fn () => '');
    }

    /** A valid PNG padded to exactly $bytes (never truncated: at least the PNG itself). */
    public static function pngOfSize(int $bytes): string
    {
        return self::file("padded-$bytes.png", fn () => str_pad(base64_decode(self::PNG), $bytes, "\0"));
    }

    /** A valid PDF padded to exactly $bytes. */
    public static function pdfOfSize(int $bytes): string
    {
        return self::file("padded-$bytes.pdf", fn () => str_pad(self::PDF, $bytes, ' '));
    }

    /**
     * @param callable(): string $content
     */
    /**
     * A real, fully decodable RGB PNG of the given dimensions, all one colour. Written by hand and
     * compressed row by row, so even a huge one costs almost no memory to build and is tiny on
     * disk (6000x6000 is ~100 KB) while GD would need 4 bytes per pixel to decode it.
     */
    public static function pngOfDimensions(int $width, int $height): string
    {
        return self::file("dimensions-{$width}x{$height}.png", function () use ($width, $height) {
            $chunk = fn (string $type, string $data) => pack('N', \strlen($data)).$type.$data.pack('N', crc32($type.$data));

            $row = "\0".str_repeat("\x40\x80\xC0", $width); // filter byte + RGB pixels
            $deflate = deflate_init(\ZLIB_ENCODING_DEFLATE, ['level' => 9]);
            $idat = '';
            for ($y = 0; $y < $height; ++$y) {
                $idat .= deflate_add($deflate, $row, \ZLIB_NO_FLUSH);
            }
            $idat .= deflate_add($deflate, '', \ZLIB_FINISH);

            return "\x89PNG\r\n\x1a\n"
                .$chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0))
                .$chunk('IDAT', $idat)
                .$chunk('IEND', '');
        });
    }

    /** A real JPEG of the given dimensions (GD; keep it small enough to build in memory). */
    public static function jpegOfDimensions(int $width, int $height): string
    {
        return self::file("dimensions-{$width}x{$height}.jpg", function () use ($width, $height) {
            $image = imagecreatetruecolor($width, $height);
            ob_start();
            imagejpeg($image, null, 50);

            return ob_get_clean();
        });
    }

    private static function file(string $name, callable $content): string
    {
        $directory = \dirname(__DIR__, 2).'/var/test/fixtures';
        $path = $directory.'/'.$name;

        if (!is_file($path)) {
            if (!is_dir($directory)) {
                mkdir($directory, 0777, true);
            }
            file_put_contents($path, $content());
        }

        return $path;
    }
}
