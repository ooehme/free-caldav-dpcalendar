<?php

declare(strict_types=1);

if ($argc !== 3)
{
	fwrite(STDERR, "Usage: create-zip.php SOURCE TARGET\n");
	exit(1);
}

$source = realpath($argv[1]);

if ($source === false || !is_dir($source))
{
	fwrite(STDERR, "Source directory not found.\n");
	exit(1);
}

$zip = new ZipArchive;
$result = $zip->open($argv[2], ZipArchive::CREATE | ZipArchive::OVERWRITE);

if ($result !== true)
{
	fwrite(STDERR, "ZIP archive could not be created.\n");
	exit(1);
}

$iterator = new RecursiveIteratorIterator(
	new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
	RecursiveIteratorIterator::SELF_FIRST
);

foreach ($iterator as $item)
{
	$relativePath = str_replace(
		DIRECTORY_SEPARATOR,
		'/',
		substr($item->getPathname(), strlen($source) + 1)
	);

	if ($item->isDir())
	{
		$zip->addEmptyDir($relativePath);
		continue;
	}

	if (!$zip->addFile($item->getPathname(), $relativePath))
	{
		$zip->close();
		fwrite(STDERR, "File could not be added: {$relativePath}\n");
		exit(1);
	}
}

if (!$zip->close())
{
	fwrite(STDERR, "ZIP archive could not be finalized.\n");
	exit(1);
}
