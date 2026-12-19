<?php

namespace App\Http\Controllers;

use App\Models\Monitor;
use Illuminate\Http\Response;

class BadgeController extends Controller
{
    public function __invoke(Monitor $monitor): Response
    {
        [$label, $color] = match ($monitor->current_status) {
            'up' => ['Operational', '#238636'],
            'down' => ['Down', '#da3633'],
            default => ['Pending', '#6e7681'],
        };
        $name = htmlspecialchars($monitor->name, ENT_QUOTES | ENT_XML1, 'UTF-8');
        $labelWidth = strlen($label) * 7 + 16;
        $nameWidth = min(220, strlen($monitor->name) * 7 + 16);
        $width = $nameWidth + $labelWidth;
        $nameCenter = $nameWidth / 2;
        $labelCenter = $nameWidth + $labelWidth / 2;
        $svg = <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" width="{$width}" height="20" role="img" aria-label="{$name}: {$label}">
  <title>{$name}: {$label}</title>
  <linearGradient id="bg" x2="0" y2="100%">
    <stop offset="0" stop-color="#555" stop-opacity=".85"/>
    <stop offset="1" stop-color="#333" stop-opacity=".85"/>
  </linearGradient>
  <clipPath id="r"><rect width="{$width}" height="20" rx="3"/></clipPath>
  <g clip-path="url(#r)">
    <rect width="{$nameWidth}" height="20" fill="url(#bg)"/>
    <rect x="{$nameWidth}" width="{$labelWidth}" height="20" fill="{$color}"/>
  </g>
  <g fill="#fff" text-anchor="middle" font-family="Verdana,DejaVu Sans,sans-serif" font-size="11">
    <text x="{$nameCenter}" y="14">{$name}</text>
    <text x="{$labelCenter}" y="14">{$label}</text>
  </g>
</svg>
SVG;

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml; charset=utf-8',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
        ]);
    }
}
