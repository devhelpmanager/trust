#!/usr/bin/env node
/**
 * Сжатые копии стилей темы (шаг 7.2; ТЗ, раздел 15: общий CSS — не больше ~40 КБ).
 *
 * Для каждого исходника — assets/css/*.css и blocks/<блок>/style.css — рядом пишется *.min.css
 * без комментариев и лишних пробелов (строки в кавычках не трогаются). На сайте подключаются сжатые
 * файлы, при SCRIPT_DEBUG — исходники (Trust\Assets::file()). Сжатые файлы лежат в репозитории:
 * на сервере сборки нет.
 *
 * После правки CSS:   node wp-theme/bin/build-css.js
 * Проверка свежести:  node wp-theme/bin/build-css.js --check   (тест tests/min.js)
 *
 * @package Trust
 */

const fs = require( 'fs' );
const path = require( 'path' );

const THEME = path.join( __dirname, '..', 'trust' );

/**
 * Сжимает CSS: убирает комментарии, схлопывает пробелы, убирает пробелы вокруг { } ; , и после «:»
 * (в селекторах пробела после двоеточия не бывает) и последнюю «;» перед «}». Строки в кавычках
 * копируются как есть.
 *
 * @param {string} css Исходный CSS.
 * @return {string} Сжатый CSS.
 */
function minify( css ) {
	const parts = [];
	let code = '';
	let i = 0;
	const flush = () => {
		if ( code ) {
			parts.push( code.replace( /\s+/g, ' ' ).replace( /\s*([{};,])\s*/g, '$1' ).replace( /:\s+/g, ':' ).replace( /;}/g, '}' ) );
			code = '';
		}
	};
	while ( i < css.length ) {
		const c = css[ i ];
		if ( '/' === c && '*' === css[ i + 1 ] ) {
			const end = css.indexOf( '*/', i + 2 );
			i = end < 0 ? css.length : end + 2;
			code += ' ';
			continue;
		}
		if ( '"' === c || "'" === c ) {
			flush();
			let j = i + 1;
			while ( j < css.length && css[ j ] !== c ) {
				j += '\\' === css[ j ] ? 2 : 1;
			}
			parts.push( css.slice( i, j + 1 ) );
			i = j + 1;
			continue;
		}
		code += c;
		i++;
	}
	flush();
	return parts.join( '' ).trim() + '\n';
}

/** Исходники: пути от корня темы. */
function sources() {
	const css = fs.readdirSync( path.join( THEME, 'assets/css' ) ).filter( ( f ) => f.endsWith( '.css' ) && ! f.endsWith( '.min.css' ) ).map( ( f ) => `assets/css/${ f }` );
	const blocks = fs.readdirSync( path.join( THEME, 'blocks' ) ).filter( ( d ) => fs.existsSync( path.join( THEME, 'blocks', d, 'style.css' ) ) ).map( ( d ) => `blocks/${ d }/style.css` );
	return [ ...css, ...blocks ];
}

/** Путь сжатой копии. */
const target = ( file ) => file.replace( /\.css$/, '.min.css' );

module.exports = { minify, sources, target, THEME };

if ( require.main === module ) {
	const check = process.argv.includes( '--check' );
	const stale = [];
	let before = 0;
	let after = 0;
	for ( const file of sources() ) {
		const src = fs.readFileSync( path.join( THEME, file ), 'utf8' );
		const min = minify( src );
		const out = path.join( THEME, target( file ) );
		before += Buffer.byteLength( src );
		after += Buffer.byteLength( min );
		if ( check ) {
			if ( ! fs.existsSync( out ) || fs.readFileSync( out, 'utf8' ) !== min ) {
				stale.push( target( file ) );
			}
		} else {
			fs.writeFileSync( out, min );
		}
	}
	if ( check ) {
		console.log( stale.length ? `Устарели сжатые стили (запустите node wp-theme/bin/build-css.js): ${ stale.join( ', ' ) }` : 'Сжатые стили свежие' );
		process.exit( stale.length ? 1 : 0 );
	}
	console.log( `Сжато файлов: ${ sources().length }, ${ Math.round( before / 1024 ) } КБ → ${ Math.round( after / 1024 ) } КБ` );
}
