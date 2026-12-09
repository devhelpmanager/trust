<?php
/**
 * Очистка SVG перед загрузкой (импорт материала): остаются только элементы и атрибуты рисунка —
 * без скриптов, обработчиков событий, внешних ссылок и вложенного HTML. Так SVG безопасно хранить
 * в медиатеке и открывать по прямой ссылке.
 *
 * @package Trust
 */

namespace Trust\Import;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- свойства DOM (documentElement, localName…).

/**
 * Очистка SVG.
 */
final class Svg {

	/**
	 * Разрешённые элементы.
	 */
	private const ELEMENTS = array(
		'svg',
		'g',
		'defs',
		'symbol',
		'use',
		'title',
		'desc',
		'path',
		'rect',
		'circle',
		'ellipse',
		'line',
		'polyline',
		'polygon',
		'text',
		'tspan',
		'textpath',
		'lineargradient',
		'radialgradient',
		'stop',
		'clippath',
		'mask',
		'pattern',
		'marker',
		'style',
		'image',
		'filter',
		'fegaussianblur',
		'feoffset',
		'feblend',
		'fecolormatrix',
		'feflood',
		'fecomposite',
		'femerge',
		'femergenode',
		'fedropshadow',
		'femorphology',
	);

	/**
	 * Разрешённые атрибуты (в нижнем регистре).
	 */
	private const ATTRIBUTES = array(
		'id',
		'class',
		'style',
		'd',
		'x',
		'y',
		'x1',
		'y1',
		'x2',
		'y2',
		'cx',
		'cy',
		'r',
		'rx',
		'ry',
		'fx',
		'fy',
		'fr',
		'width',
		'height',
		'viewbox',
		'preserveaspectratio',
		'fill',
		'fill-opacity',
		'fill-rule',
		'clip-rule',
		'stroke',
		'stroke-width',
		'stroke-linecap',
		'stroke-linejoin',
		'stroke-dasharray',
		'stroke-dashoffset',
		'stroke-miterlimit',
		'stroke-opacity',
		'opacity',
		'transform',
		'points',
		'offset',
		'stop-color',
		'stop-opacity',
		'gradientunits',
		'gradienttransform',
		'spreadmethod',
		'clip-path',
		'mask',
		'filter',
		'font-family',
		'font-size',
		'font-weight',
		'font-style',
		'text-anchor',
		'dominant-baseline',
		'alignment-baseline',
		'baseline-shift',
		'letter-spacing',
		'word-spacing',
		'dx',
		'dy',
		'rotate',
		'textlength',
		'lengthadjust',
		'xmlns',
		'xmlns:xlink',
		'version',
		'href',
		'xlink:href',
		'patternunits',
		'patterncontentunits',
		'patterntransform',
		'maskunits',
		'maskcontentunits',
		'clippathunits',
		'filterunits',
		'primitiveunits',
		'stddeviation',
		'in',
		'in2',
		'result',
		'mode',
		'values',
		'type',
		'flood-color',
		'flood-opacity',
		'operator',
		'k1',
		'k2',
		'k3',
		'k4',
		'radius',
		'markerwidth',
		'markerheight',
		'refx',
		'refy',
		'orient',
		'markerunits',
		'visibility',
		'display',
		'overflow',
		'color',
		'vector-effect',
		'shape-rendering',
		'text-rendering',
		'paint-order',
		'mix-blend-mode',
		'isolation',
		'role',
		'aria-label',
		'aria-hidden',
		'focusable',
		'xml:space',
		'startoffset',
		'method',
		'spacing',
		'side',
		'path',
		'pathlength',
	);

	/**
	 * Чистый SVG или ошибка.
	 *
	 * @param string $svg Текст SVG.
	 * @return string|\WP_Error
	 */
	public static function clean( string $svg ) {
		if ( ! class_exists( 'DOMDocument' ) ) {
			return new \WP_Error( 'trust_svg_dom', __( 'На сервере нет расширения DOM — SVG не загрузить.', 'trust' ) );
		}
		if ( preg_match( '/<!DOCTYPE|<!ENTITY/i', $svg ) ) {
			return new \WP_Error( 'trust_svg_doctype', __( 'в SVG есть DOCTYPE или ENTITY — уберите их', 'trust' ) );
		}
		$dom   = new \DOMDocument();
		$state = libxml_use_internal_errors( true );
		$ok    = $dom->loadXML( $svg, LIBXML_NONET | LIBXML_NOBLANKS );
		libxml_clear_errors();
		libxml_use_internal_errors( $state );
		$root = $dom->documentElement;
		if ( ! $ok || ! $root || 'svg' !== strtolower( $root->localName ) ) {
			return new \WP_Error( 'trust_svg_invalid', __( 'файл не похож на SVG (ошибка разметки)', 'trust' ) );
		}
		self::walk( $root );
		return (string) $dom->saveXML( $root );
	}

	/**
	 * Размер рисунка: ширина и высота (из атрибутов или viewBox).
	 *
	 * @param string $svg Текст SVG.
	 * @return array{0: int, 1: int}
	 */
	public static function size( string $svg ): array {
		$width  = 0;
		$height = 0;
		if ( preg_match( '/<svg\b[^>]*>/i', $svg, $tag ) ) {
			if ( preg_match( '/\bviewBox\s*=\s*["\']\s*[-\d.]+[\s,]+[-\d.]+[\s,]+([\d.]+)[\s,]+([\d.]+)/i', $tag[0], $m ) ) {
				$width  = (int) round( (float) $m[1] );
				$height = (int) round( (float) $m[2] );
			}
			if ( preg_match( '/\swidth\s*=\s*["\']\s*([\d.]+)(px)?\s*["\']/i', $tag[0], $w ) && preg_match( '/\sheight\s*=\s*["\']\s*([\d.]+)(px)?\s*["\']/i', $tag[0], $h ) ) {
				$width  = (int) round( (float) $w[1] );
				$height = (int) round( (float) $h[1] );
			}
		}
		return array( max( 1, $width ), max( 1, $height ) );
	}

	/**
	 * Обходит элементы: лишние удаляет, у остальных чистит атрибуты.
	 *
	 * @param \DOMElement $node Элемент.
	 */
	private static function walk( \DOMElement $node ): void {
		foreach ( iterator_to_array( $node->attributes ) as $attr ) {
			$name  = strtolower( $attr->nodeName );
			$value = (string) $attr->nodeValue;
			if ( ! in_array( $name, self::ATTRIBUTES, true ) || ! self::safe_value( $name, $value ) ) {
				$node->removeAttributeNode( $attr );
			}
		}
		// Ссылки разворачиваются заранее: их содержимое проверяется вместе с остальными.
		foreach ( iterator_to_array( $node->childNodes ) as $child ) {
			if ( $child instanceof \DOMElement && 'a' === strtolower( $child->localName ) ) {
				while ( $child->firstChild ) {
					$node->insertBefore( $child->firstChild, $child );
				}
				$node->removeChild( $child );
			}
		}
		foreach ( iterator_to_array( $node->childNodes ) as $child ) {
			if ( $child instanceof \DOMElement ) {
				if ( ! in_array( strtolower( $child->localName ), self::ELEMENTS, true ) ) {
					$node->removeChild( $child );
					continue;
				}
				if ( 'style' === strtolower( $child->localName ) ) {
					$child->textContent = self::safe_css( $child->textContent );
				}
				self::walk( $child );
			} elseif ( $child instanceof \DOMProcessingInstruction || $child instanceof \DOMComment ) {
				$node->removeChild( $child );
			}
		}
	}

	/**
	 * Безопасно ли значение атрибута: ссылки — только на элементы рисунка («#…») или встроенные
	 * картинки (data:image/png|jpeg|webp|gif), без url() на внешние адреса и javascript.
	 *
	 * @param string $name  Атрибут.
	 * @param string $value Значение.
	 */
	private static function safe_value( string $name, string $value ): bool {
		$plain = strtolower( (string) preg_replace( '/\s+/', '', $value ) );
		if ( str_contains( $plain, 'javascript:' ) || str_contains( $plain, 'expression(' ) ) {
			return false;
		}
		if ( in_array( $name, array( 'href', 'xlink:href' ), true ) ) {
			return str_starts_with( $plain, '#' ) || (bool) preg_match( '~^data:image/(png|jpe?g|webp|gif);base64,~', $plain );
		}
		if ( 'style' === $name ) {
			return self::safe_css( $value ) === $value;
		}
		return ! preg_match( '/url\(\s*["\']?(?!#)/i', $value );
	}

	/**
	 * CSS без @import и url() на внешние адреса.
	 *
	 * @param string $css CSS.
	 */
	private static function safe_css( string $css ): string {
		$css = (string) preg_replace( '/@import[^;]*;?/i', '', $css );
		$css = (string) preg_replace( '/url\(\s*["\']?(?!#)[^)]*\)/i', 'none', $css );
		return (string) preg_replace( '/expression\s*\(|javascript:/i', '', $css );
	}
}
