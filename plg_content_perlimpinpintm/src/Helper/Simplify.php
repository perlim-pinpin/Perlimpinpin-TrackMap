<?php

/**
 * @package      Perlimpinpin TrackMap
 * @copyright    Copyright (c) 2026 Perlimpin.fr All rights reserved
 * @license      GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Perlimpinpin\Plugin\Content\Perlimpinpintm\Helper;

// Empêche l'accès direct au fichier
\defined('_JEXEC') or die;

/**
 * Réduit le nombre de points d'un fichier GPX (algorithme de Douglas-Peucker).
 *
 * Le fichier d'origine n'est jamais modifié : la version réduite est construite en recopiant le texte du GPX
 * et en retirant les éléments <trkpt> supprimés ; tout le reste (waypoints, itinéraires, extensions, heures) est conservé tel quel.
 *
 * Chaque point reçoit un « poids » : l'écart (en mètres) à partir duquel il devient indispensable. Une seule passe de calcul sert
 * ensuite à tous les critères : écart maximal toléré, nombre maximal de points, poids maximal du fichier.
 * Le premier et le dernier point de chaque segment, ainsi que les points d'altitude minimale et maximale, sont toujours conservés.
 */
final class Simplify
{
	// Poids d'un point qu'on ne supprime jamais
	private const KEEP = INF;

	/** Position, longueur, coordonnées et segment de chaque point de trace du texte GPX (recherche des balises une à une, sans expression régulière géante) */
	private static function scan(string $gpx): array
	{
		// Segments : paires balise ouvrante / balise fermante
		$segRanges = [];
		if (preg_match_all('~<(/?)(?:[\w.-]+:)?trkseg\b~', $gpx, $tags, PREG_OFFSET_CAPTURE | PREG_SET_ORDER) === false) {
			throw new \RuntimeException('PERLIMPINPINTM_RED_ERR_PARSE');
		}
		$open = null;
		foreach ($tags as $tag) {
			if ($tag[1][0] === '') {
				$open = $tag[0][1];
			} elseif ($open !== null) {
				$segRanges[] = [$open, $tag[0][1]];
				$open        = null;
			}
		}

		// Points : balise ouvrante, puis balise fermante la plus proche (lecture au fil du texte : peu de mémoire même pour 300 000 points)
		$re = '~<((?:[\w.-]+:)?)trkpt\b([^>]*)>~';

		$p   = ['start' => [], 'len' => [], 'lat' => [], 'lon' => [], 'ele' => [], 'seg' => []];
		$r   = 0;
		$n   = \count($segRanges);
		$pos = 0;

		while (true) {
			$found = preg_match($re, $gpx, $hit, PREG_OFFSET_CAPTURE, $pos);
			if ($found === false) {
				throw new \RuntimeException('PERLIMPINPINTM_RED_ERR_PARSE');
			}
			if ($found === 0) {
				break;
			}
			$off   = $hit[0][1];
			$attrs = $hit[2][0];
			$end   = $off + \strlen($hit[0][0]);
			$pos   = $end;
			$inner = '';
			if (substr($attrs, -1) !== '/') {
				$close = strpos($gpx, '</' . $hit[1][0] . 'trkpt', $end);
				if ($close === false) {
					continue;
				}
				$inner = substr($gpx, $end, $close - $end);
				$gt    = strpos($gpx, '>', $close);
				$end   = $gt === false ? \strlen($gpx) : $gt + 1;
				$pos   = $end;
			}
			if (!preg_match('~\blat\s*=\s*["\']([-+0-9.eE]+)["\']~', $attrs, $la) || !preg_match('~\blon\s*=\s*["\']([-+0-9.eE]+)["\']~', $attrs, $lo)) {
				continue;
			}
			$ele = null;
			if ($inner !== '' && preg_match('~<(?:[\w.-]+:)?ele>\s*([-+0-9.eE]+)\s*<~', $inner, $e)) {
				$ele = (float) $e[1];
			}
			// Le point entraîne avec lui les espaces et sauts de ligne qui le précèdent
			$start = $off;
			while ($start > 0 && strpos(" \t\r\n", $gpx[$start - 1]) !== false) {
				$start--;
			}
			while ($r < $n && $off >= $segRanges[$r][1]) {
				$r++;
			}
			$p['start'][] = $start;
			$p['len'][]   = $end - $start;
			$p['lat'][]   = (float) $la[1];
			$p['lon'][]   = (float) $lo[1];
			$p['ele'][]   = $ele;
			$p['seg'][]   = ($r < $n && $off >= $segRanges[$r][0]) ? $r : -1;
		}

		return $p;
	}

	/** Poids (écart en mètres) de chaque point, Douglas-Peucker sans récursion */
	private static function weights(array $p): array
	{
		$count = \count($p['lat']);
		$w     = array_fill(0, $count, 0.0);
		$i     = 0;

		while ($i < $count) {
			$j = $i;
			while ($j + 1 < $count && $p['seg'][$j + 1] === $p['seg'][$i]) {
				$j++;
			}
			$w[$i] = self::KEEP;
			$w[$j] = self::KEEP;

			if ($j - $i >= 2) {
				// Projection locale en mètres (précise à l'échelle d'une trace)
				$lat0 = 0.0;
				for ($k = $i; $k <= $j; $k++) {
					$lat0 += $p['lat'][$k];
				}
				$kx = cos(deg2rad($lat0 / ($j - $i + 1))) * 111320.0;
				$x  = [];
				$y  = [];
				for ($k = $i; $k <= $j; $k++) {
					$x[$k] = $p['lon'][$k] * $kx;
					$y[$k] = $p['lat'][$k] * 111132.0;
				}

				$stack = [[$i, $j, self::KEEP]];
				while ($stack) {
					[$a, $b, $bound] = array_pop($stack);
					if ($b - $a < 2) {
						continue;
					}
					$dx  = $x[$b] - $x[$a];
					$dy  = $y[$b] - $y[$a];
					$len = $dx * $dx + $dy * $dy;
					$max = -1.0;
					$at  = $a + 1;
					for ($k = $a + 1; $k < $b; $k++) {
						$px = $x[$k] - $x[$a];
						$py = $y[$k] - $y[$a];
						if ($len > 0.0) {
							$t = ($px * $dx + $py * $dy) / $len;
							$t = $t < 0.0 ? 0.0 : ($t > 1.0 ? 1.0 : $t);
							$ex = $px - $t * $dx;
							$ey = $py - $t * $dy;
						} else {
							$ex = $px;
							$ey = $py;
						}
						$d = $ex * $ex + $ey * $ey;
						if ($d > $max) {
							$max = $d;
							$at  = $k;
						}
					}
					$max = sqrt($max);
					if ($max < 1e-9) {
						// Tous les points intermédiaires sont alignés : aucun n'est nécessaire
						continue;
					}
					$w[$at] = $max < $bound ? $max : $bound;
					$stack[] = [$a, $at, $w[$at]];
					$stack[] = [$at, $b, $w[$at]];
				}
			}
			$i = $j + 1;
		}

		// Altitudes minimale et maximale de la trace : toujours conservées
		$lo = null;
		$hi = null;
		for ($k = 0; $k < $count; $k++) {
			if ($p['ele'][$k] === null) {
				continue;
			}
			if ($lo === null || $p['ele'][$k] < $p['ele'][$lo]) {
				$lo = $k;
			}
			if ($hi === null || $p['ele'][$k] > $p['ele'][$hi]) {
				$hi = $k;
			}
		}
		if ($lo !== null) {
			$w[$lo] = self::KEEP;
			$w[$hi] = self::KEEP;
		}

		return $w;
	}

	/** Lecture du fichier : nombre de points, de segments, poids ; sert à l'affichage avant le calcul */
	public static function analyse(string $gpx): array
	{
		$p = self::scan($gpx);
		if (!$p['lat']) {
			throw new \RuntimeException('PERLIMPINPINTM_RED_ERR_NOTRK');
		}

		return ['bytes' => \strlen($gpx), 'points' => \count($p['lat']), 'segments' => \count(array_unique($p['seg']))];
	}

	/**
	 * Calcule les versions réduites.
	 *
	 * @param   string     $gpx     Texte du fichier GPX
	 * @param   float|null $meters  Écart maximal toléré en mètres, ou null
	 * @param   int|null   $kb      Poids maximal du fichier en Ko (1 Ko = 1024 octets), ou null
	 * @param   int|null   $max     Nombre maximal de points, ou null
	 *
	 * @return  array  Liste de versions : ['kind' => 'simplify'|'weight'|'maxpts'|'all', 'points', 'bytes', 'error', 'reached', 'gpx']
	 */
	public static function versions(string $gpx, ?float $meters, ?int $kb, ?int $max): array
	{
		// L'en-tête indique que la version réduite vient du plugin ; fait avant le calcul pour que les poids restent exacts
		$gpx = self::stamp($gpx);
		$p   = self::scan($gpx);
		if (!$p['lat']) {
			throw new \RuntimeException('PERLIMPINPINTM_RED_ERR_NOTRK');
		}
		$w     = self::weights($p);
		$total = \strlen($gpx);

		$thr = [];
		if ($meters !== null) {
			$thr['simplify'] = [$meters, true];
		}
		if ($max !== null) {
			$thr['maxpts'] = self::thresholdForCount($w, $max);
		}
		if ($kb !== null) {
			$thr['weight'] = self::thresholdForSize($w, $p['len'], $total, $kb * 1024);
		}

		$out = [];
		foreach ($thr as $kind => [$t, $reached]) {
			$out[] = self::build($gpx, $p, $w, $t, $kind, $reached);
		}
		if (\count($thr) > 1) {
			$t       = max(array_column($thr, 0));
			$reached = !\in_array(false, array_column($thr, 1), true);
			$all     = self::build($gpx, $p, $w, $t, 'all', $reached);
			// Les objectifs de nombre de points et de poids sont revérifiés sur la version finale
			if ($max !== null && $all['points'] > $max) {
				$all['reached'] = false;
			}
			if ($kb !== null && $all['bytes'] > $kb * 1024) {
				$all['reached'] = false;
			}
			$out[] = $all;
		}

		return $out;
	}

	/**
	 * En-tête de la version réduite : le fichier est maintenant produit par le plugin (attribut creator et lien des métadonnées).
	 * Le créateur d'origine n'est pas perdu : il est repris dans un commentaire XML placé avant l'élément gpx.
	 */
	private static function stamp(string $gpx): string
	{
		if (!preg_match('~<((?:[\w.-]+:)?)gpx\b[^>]*>~s', $gpx, $m, PREG_OFFSET_CAPTURE)) {
			return $gpx;
		}
		$tag      = $m[0][0];
		$original = '';
		if (preg_match('~\bcreator\s*=\s*(["\'])(.*?)\1~s', $tag, $c)) {
			$original = trim(html_entity_decode($c[2], ENT_QUOTES | ENT_XML1, 'UTF-8'));
			$new      = preg_replace('~\bcreator\s*=\s*(["\']).*?\1~s', 'creator="Perlimpinpin TrackMap"', $tag, 1);
		} else {
			$new = preg_replace('~^<(\S+)~', '<$1 creator="Perlimpinpin TrackMap"', $tag, 1);
		}
		$note = '<!-- Reduced by Perlimpinpin TrackMap' . ($original !== '' ? '. Original file created by: ' . str_replace('--', '-', $original) : '') . ' -->' . "\n";
		$out  = substr($gpx, 0, $m[0][1]) . $note . $new . substr($gpx, $m[0][1] + \strlen($tag));

		// Lien des métadonnées (par exemple « Garmin Connect ») : remplacé par celui du plugin
		return (string) preg_replace('~(<metadata\b[^>]*>.*?)<link\b[^>]*>.*?</link>~s', '$1<link href="https://www.perlimpinpin.fr"><text>Perlimpinpin TrackMap</text></link>', $out, 1);
	}

	// Seuil qui laisse au plus $max points
	private static function thresholdForCount(array $w, int $max): array
	{
		$count = \count($w);
		if ($count <= $max) {
			return [-1.0, true];
		}
		$sorted = $w;
		rsort($sorted);
		$t = $sorted[$max];

		return [$t, $t !== self::KEEP];
	}

	// Seuil qui ramène le fichier à $target octets au plus (suppression par ordre de poids croissant)
	private static function thresholdForSize(array $w, array $len, int $total, int $target): array
	{
		if ($total <= $target) {
			return [-1.0, true];
		}
		$order = [];
		foreach ($w as $k => $v) {
			if ($v !== self::KEEP) {
				$order[$k] = $v;
			}
		}
		asort($order);

		$size = $total;
		$last = -1.0;
		$keys = array_keys($order);
		$n    = \count($keys);
		for ($i = 0; $i < $n; $i++) {
			$k      = $keys[$i];
			$size  -= $len[$k];
			$last   = $order[$k];
			// On ne s'arrête qu'à la fin d'un groupe de poids identiques, pour que le seuil reste cohérent
			if ($size <= $target && ($i + 1 === $n || $order[$keys[$i + 1]] > $last)) {
				return [$last, true];
			}
		}

		return [$last, false];
	}

	private static function build(string $gpx, array $p, array $w, float $t, string $kind, bool $reached): array
	{
		$parts = [];
		$pos   = 0;
		$kept  = 0;
		$err   = 0.0;
		$count = \count($w);

		for ($k = 0; $k < $count; $k++) {
			if ($w[$k] === self::KEEP || $w[$k] > $t) {
				$kept++;
				continue;
			}
			$parts[] = substr($gpx, $pos, $p['start'][$k] - $pos);
			$pos     = $p['start'][$k] + $p['len'][$k];
			if ($w[$k] > $err) {
				$err = $w[$k];
			}
		}
		$parts[] = substr($gpx, $pos);
		$text    = implode('', $parts);

		return ['kind' => $kind, 'points' => $kept, 'bytes' => \strlen($text), 'error' => round($err, 2), 'reached' => $reached, 'gpx' => $text];
	}
}
