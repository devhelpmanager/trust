<?php
/**
 * Инструкция для Claude и шаблоны материалов (папка темы import/): постоянный текст правил —
 * здесь, справочник блоков и примеры — собираются из полей и примеров блоков (fields.php,
 * example.php), поэтому совпадают с сайтом. Пересобрать: `wp trust import docs` (тест import.js
 * проверяет, что файлы в теме совпадают со сборкой).
 *
 * @package Trust
 */

namespace Trust\Import;

use Trust\Blocks;
use Trust\Icons;

defined( 'ABSPATH' ) || exit;

/**
 * Инструкция и шаблоны.
 */
final class Docs {

	/**
	 * Папка в теме.
	 */
	private const DIR = 'import';

	/**
	 * Шаблоны: тип материала => файл.
	 */
	private const TEMPLATES = array(
		'article' => 'shablon-statya.md',
		'service' => 'shablon-usluga.md',
		'answer'  => 'shablon-otvet.md',
	);

	/**
	 * Файлы для скачивания: имя => подпись.
	 *
	 * @return array<string, string>
	 */
	public static function files(): array {
		return array(
			'instrukciya.md'    => __( 'Инструкция для Claude', 'trust' ),
			'shablon-statya.md' => __( 'Шаблон: статья блога', 'trust' ),
			'shablon-usluga.md' => __( 'Шаблон: страница услуги', 'trust' ),
			'shablon-otvet.md'  => __( 'Шаблон: ответ на вопрос', 'trust' ),
		);
	}

	/**
	 * Адрес файла.
	 *
	 * @param string $file Имя файла.
	 */
	public static function url( string $file ): string {
		return get_theme_file_uri( self::DIR . '/' . $file );
	}

	/**
	 * Собирает и записывает все файлы.
	 *
	 * @return string[] Пути.
	 */
	public static function write(): array {
		$dir = TRUST_DIR . '/' . self::DIR;
		wp_mkdir_p( $dir );
		$paths = array();
		foreach ( self::build() as $file => $text ) {
			file_put_contents( $dir . '/' . $file, $text ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- файлы темы (команда разработчика).
			$paths[] = $dir . '/' . $file;
		}
		return $paths;
	}

	/**
	 * Все файлы: имя => текст.
	 *
	 * @return array<string, string>
	 */
	public static function build(): array {
		$out = array( 'instrukciya.md' => self::instruction() );
		foreach ( self::TEMPLATES as $type => $file ) {
			$out[ $file ] = self::template( $type );
		}
		return $out;
	}

	// ===================== Инструкция =====================

	/**
	 * Текст инструкции.
	 */
	private static function instruction(): string {
		$types = Importer::TYPES;
		$out   = array();
		$out[] = '# Инструкция для Claude: файл материала для загрузки на сайт';
		$out[] = '';
		$out[] = '> Этот файл собирается автоматически из настроек блоков сайта (`wp trust import docs`). Не правьте его вручную — правила меняются в теме.';
		$out[] = '';
		$out[] = '## 1. Задача';
		$out[] = '';
		$out[] = 'Автор присылает тебе готовый текст материала, картинки и файлы. Текст размечен «краткими системными названиями» — как показать каждую часть на странице (абзац, заголовок H2, список, `faq`, `quote`…). Ты собираешь из этого **один файл для загрузки на сайт** — его автор загрузит в админке («Загрузить готовый материал»), и сайт создаст материал: ' . mb_strtolower( implode( ', ', $types ) ) . '.';
		$out[] = '';
		$out[] = '- Отдай **ZIP-архив** `material.zip`: в нём `material.md` (текст по правилам ниже) и **все** картинки и файлы, на которые он ссылается, под теми же именами. Папки внутри архива не важны.';
		$out[] = '- Если создать архив нельзя — отдай `material.md` и перечисли файлы, которые автор приложит при загрузке вместе с ним.';
		$out[] = '- Картинки SVG можно положить в архив файлом `.svg` (скрипты и внешние ссылки сайт удалит). JPG и PNG сайт сам переведёт в WebP.';
		$out[] = '';
		$out[] = '## 2. Главное правило: текст не меняется';
		$out[] = '';
		$out[] = '- **Не редактируй, не исправляй, не сокращай, не переводи и не дополняй текст автора.** Каждый знак остаётся как есть: слова, опечатки, кавычки «ёлочки» и "лапки", тире и дефисы, буква «ё», пробелы, эмодзи.';
		$out[] = '- Ты только раскладываешь текст по разметке: что абзац, что заголовок, что пункт списка, что поле блока.';
		$out[] = '- **Не придумывай текст, который попадёт на страницу**: заголовки, подписи, описания картинок (alt), тексты кнопок, вопросы и ответы. Всё это пишет автор.';
		$out[] = '- Нет текста для **обязательного** поля блока — не выдумывай: спроси автора.';
		$out[] = '- Описание картинки (alt) автор не дал — оставь пустым: сайт возьмёт его из имени файла. Поэтому давай картинкам понятные имена латиницей, как назвал автор (например, `skhema-proezda.png`).';
		$out[] = '- Знаки разметки, которые в тексте должны остаться знаками, экранируй `\\` (см. раздел 5): `\\*`, `\\_`, `\\#`, `1\\.` в начале абзаца.';
		$out[] = '';
		$out[] = '## 3. Что выбирается в админке, а не в файле';
		$out[] = '';
		$out[] = 'Рубрика, теги, родительская услуга, автор, кто отвечает на вопрос, тема вопроса, статьи по теме и публикация (сейчас, отложенная, черновик) — автор выбирает при загрузке. **В файл их не пиши.** Адрес страницы сайт составит из H1 транслитом.';
		$out[] = '';
		$out[] = '## 4. Устройство файла `material.md`';
		$out[] = '';
		$out[] = 'Кодировка UTF-8. Порядок: шапка → строка `# H1` → текст и блоки в том порядке, в каком они идут на странице. Комментарии `<!-- … -->` сайт пропускает.';
		$out[] = '';
		$out[] = '```markdown';
		$out[] = '---';
		$out[] = 'type: article';
		$out[] = 'title: SEO title';
		$out[] = 'description: Meta description';
		$out[] = '---';
		$out[] = '';
		$out[] = '# Название материала';
		$out[] = '';
		$out[] = 'Первый абзац.';
		$out[] = '```';
		$out[] = '';
		$out[] = '### 4.1. Шапка';
		$out[] = '';
		$out[] = 'Между строками `---`, каждая строка — `ключ: значение` в одну строку. Пустые ключи можно не писать.';
		$out[] = '';
		$out[] = '| Ключ | Что это | ' . implode( ' | ', $types ) . ' |';
		$out[] = '|---|---|---|---|---|';
		$keys  = array(
			'type'        => array( 'Тип материала: `article` — статья блога, `service` — страница услуги, `answer` — ответ на вопрос. **Обязательно.**', array( 'article', 'service', 'answer' ) ),
			'title'       => array( 'SEO title — заголовок вкладки и сниппета в поиске. Пусто — H1.', array( 'article', 'service', 'answer' ) ),
			'description' => array( 'Meta description — описание для поиска.', array( 'article', 'service', 'answer' ) ),
			'og_image'    => array( 'Картинка для соцсетей (файл). Пусто — обложка или картинка сайта.', array( 'article', 'service', 'answer' ) ),
			'excerpt'     => array( 'Анонс: вводный абзац над текстом и текст карточки в блоге.', array( 'article' ) ),
			'cover'       => array( 'Обложка статьи (файл картинки).', array( 'article' ) ),
			'cover_alt'   => array( 'Описание обложки (alt). Пусто — из имени файла.', array( 'article' ) ),
			'asker'       => array( 'Имя спросившего. **Обязательно.**', array( 'answer' ) ),
			'asked_at'    => array( 'Дата вопроса `ГГГГ-ММ-ДД`. Пусто — не показывается.', array( 'answer' ) ),
		);
		foreach ( $keys as $key => $row ) {
			$cells = array_map( static fn( $t ) => in_array( $t, $row[1], true ) ? '✓' : '—', array_keys( $types ) );
			$out[] = '| `' . $key . '` | ' . $row[0] . ' | ' . implode( ' | ', $cells ) . ' |';
		}
		$out[] = '';
		$out[] = '### 4.2. H1';
		$out[] = '';
		$out[] = 'Сразу после шапки — одна строка `# Название`: H1 страницы, название в списках и хлебных крошках, из него — адрес страницы. `#` больше нигде не используется.';
		$out[] = '';
		$out[] = self::text_elements();
		$out[] = self::block_syntax();
		$out[] = self::field_types();
		$out[] = self::availability();
		$out[] = self::reference();
		$out[] = self::icons();
		$out[] = '## 10. Проверка перед тем, как отдать файл';
		$out[] = '';
		$out[] = '1. Текст автора не изменён ни в одном знаке; ничего не добавлено от себя.';
		$out[] = '2. Шапка между `---`, есть `type`; у ответа — `asker` и блок `::: question`.';
		$out[] = '3. Первая строка после шапки — `# H1`; у страницы услуги сразу за ней — `::: hero-service`.';
		$out[] = '4. Каждый `::: имя` закрыт строкой `:::`; JSON внутри — валидный (двойные кавычки, `\\"` внутри текста, без запятой в конце списка).';
		$out[] = '5. Блоки и поля — только из справочника для этого типа материала; обязательные поля заполнены текстом автора.';
		$out[] = '6. Все картинки и файлы, упомянутые в тексте, лежат в архиве под теми же именами.';
		$out[] = '';
		$out[] = 'Если сайт найдёт ошибку, он ничего не создаст и покажет список ошибок с номерами строк `material.md` — исправь их и отдай файл заново.';
		$out[] = '';
		return implode( "\n", $out );
	}

	/**
	 * Раздел «Текст»: элементы и разметка.
	 */
	private static function text_elements(): string {
		$rows = array(
			array( '`p`', 'Абзац', 'Обычный текст. Абзацы — через пустую строку. Перенос строки внутри абзаца сохраняется как перенос.', 'Первый абзац.' ),
			array( '`h2` `h3` `h4`', 'Заголовки', '`## Заголовок`, `### Заголовок`, `#### Заголовок`. **В ответе на вопрос разделы — `###`** (H2 «Ответ специалиста» выводит сайт).', '## Что такое robots.txt' ),
			array( '`ul`', 'Маркированный список', 'Каждый пункт — строка `- текст`; вложенный — с отступом 2 пробела.', '- пункт' ),
			array( '`ol`', 'Нумерованный список (шаги в кругах)', '`1. текст`, `2. текст`. Жирное начало пункта — заголовок шага: `1. **Откройте файл** Наберите адрес…`. Нумерация на сайте — всегда с 1.', '1. **Шаг** Описание шага' ),
			array( '`blockquote`', 'Цитата (линия слева)', 'Строки начинаются с `> `; пустая строка `>` — новый абзац цитаты.', '> Текст цитаты' ),
			array( '`important`', 'Цитата «Важно»', 'Блок `::: important` … `:::`, внутри — абзацы.', '::: important' ),
			array( '`table`', 'Таблица', 'Строки `| … | … |`, первая — заголовки, вторая — `|---|---|`. `\\|` — знак внутри ячейки. Подпись или «первая колонка — заголовки строк» — блоком `::: table` (ниже).', '| Параметр | Значение |' ),
			array( '`img`', 'Картинка в тексте', 'Отдельной строкой: `![описание](файл.png "Подпись")`. Описание и подпись — необязательны.', '![Схема](skhema.png "Подпись")' ),
			array( '`hr`', 'Разделитель', 'Строка `---`.', '---' ),
		);
		$out  = array( '## 5. Текст', '', 'Текст пишется в Markdown. Системные названия — как в разметке автора.', '', '| Название | Что это | Как писать | Пример |', '|---|---|---|---|' );
		foreach ( $rows as $row ) {
			$out[] = '| ' . $row[0] . ' | ' . $row[1] . ' | ' . str_replace( '|', '\\|', $row[2] ) . ' | `' . str_replace( '|', '\\|', $row[3] ) . '` |';
		}
		$out[] = '';
		$out[] = '**Оформление внутри текста** (абзацы, пункты, ячейки, заголовки, подписи): `**жирный**`, `*курсив*`, `[текст ссылки](https://адрес)`, `` `код` ``. Адрес ссылки — `https://…`, `http://…`, `mailto:…`, `tel:…`, адрес сайта от `/` (`/blog/robots-txt-proverka/`) или якорь `#…`. Других вариантов (подчёркивание, цвет, HTML) нет.';
		$out[] = '';
		$out[] = '**Экранирование:** если в тексте нужен сам знак, а не разметка, — поставь перед ним `\\`: `\\*`, `\\_`, `\\[`, `\\#`, `\\>`, `\\|`, `\\\\`; абзац, который начинается с «1.» и не должен стать списком, — `1\\. Текст`. Внутри `` `кода` `` экранировать не нужно.';
		$out[] = '';
		$out[] = '**Таблица с подписью** и/или первой колонкой-заголовками строк:';
		$out[] = '';
		$out[] = '```markdown';
		$out[] = '::: table';
		$out[] = '{"caption": "Подпись таблицы", "row_headers": true}';
		$out[] = '| Директива | Что делает |';
		$out[] = '|---|---|';
		$out[] = '| Disallow | Запрещает сканировать |';
		$out[] = ':::';
		$out[] = '```';
		$out[] = '';
		$out[] = '**Цитата «Важно»:**';
		$out[] = '';
		$out[] = '```markdown';
		$out[] = '::: important';
		$out[] = 'Главная мысль раздела.';
		$out[] = ':::';
		$out[] = '```';
		$out[] = '';
		$out[] = '**Кнопки** (только страница услуги), системное название `buttons`:';
		$out[] = '';
		$out[] = '```markdown';
		$out[] = '::: buttons';
		$out[] = '{"buttons": [{"text": "Текст кнопки", "url": "/kontakty/"}]}';
		$out[] = ':::';
		$out[] = '```';
		$out[] = '';
		$out[] = '**Текст вопроса** (только ответ на вопрос, обязательно), `question` — как написал спросивший, абзацы через пустую строку, без разметки:';
		$out[] = '';
		$out[] = '```markdown';
		$out[] = '::: question';
		$out[] = 'Текст вопроса.';
		$out[] = ':::';
		$out[] = '```';
		$out[] = '';
		return implode( "\n", $out );
	}

	/**
	 * Раздел «Блоки»: синтаксис.
	 */
	private static function block_syntax(): string {
		$out   = array( '## 6. Блоки сайта', '' );
		$out[] = 'Блок — строка `::: системное-название`, сразу под ней — **JSON с полями** блока, в конце — строка `:::`. У блоков, внутри которых есть текст (например, `how-i-would`), после JSON идёт обычный текст (абзацы, списки).';
		$out[] = '';
		$out[] = '```markdown';
		$out[] = '::: faq';
		$out[] = '{';
		$out[] = '    "title": "Частые вопросы",';
		$out[] = '    "questions": [';
		$out[] = '        { "question": "Сколько длится аудит?", "answer": "Две недели.\\n\\nТочный срок — в договоре." }';
		$out[] = '    ]';
		$out[] = '}';
		$out[] = ':::';
		$out[] = '```';
		$out[] = '';
		$out[] = '- JSON: ключи и строки — в двойных кавычках; кавычка `"` внутри текста — `\\"`; перенос строки внутри текста — `\\n`, новый абзац — `\\n\\n`; без запятой после последнего элемента.';
		$out[] = '- Пиши только нужные поля: незаполненное поле берёт значение по умолчанию (как в редакторе). Поле, которого нет в справочнике блока, — ошибка.';
		$out[] = '- Блоки, которые сами берут данные сайта (статьи, отзывы, кейсы, сотрудники, вакансии), выводят их автоматически; в JSON — только настройки (сколько показать, какую рубрику) или названия конкретных записей, если автор их указал.';
		$out[] = '';
		return implode( "\n", $out );
	}

	/**
	 * Раздел «Типы полей».
	 */
	private static function field_types(): string {
		$rows = array(
			array( 'текст', 'Строка как есть, без разметки: `"Заголовок блока"`.' ),
			array( 'текст в несколько строк', 'Строка; перенос строки — `\\n`, абзац — `\\n\\n` (если поле их показывает). Без разметки.' ),
			array( 'текст с оформлением', 'Markdown в строке: абзацы через `\\n\\n`, списки (`- `, `1. `) через `\\n`, `**жирный**`, `*курсив*`, `[ссылка](адрес)`, `` `код` ``.' ),
			array( 'выбор', 'Одно значение из списка (можно писать подпись варианта): `"white"`.' ),
			array( 'несколько из списка', 'Список значений: `["seo", "ppc"]`.' ),
			array( 'да / нет', '`true` или `false`.' ),
			array( 'число', 'Число без кавычек: `5`, `12500`.' ),
			array( 'дата', '`"ГГГГ-ММ-ДД"`.' ),
			array( 'ссылка', '`{"text": "Текст кнопки", "url": "/kontakty/"}` или только адрес `"/kontakty/"`; `"new_tab": true` — в новой вкладке. `"#callback-modal"` — окно «Заказать обратный звонок».' ),
			array( 'адрес', 'Полный адрес `"https://…"` (видео, сайт клиента).' ),
			array( 'email', '`"info@example.ru"`.' ),
			array( 'картинка', 'Имя файла в архиве `"skhema.png"` или `{"file": "skhema.png", "alt": "Описание"}`.' ),
			array( 'файл', 'Имя файла в архиве: `"prajs.pdf"`.' ),
			array( 'список строк', 'Список объектов с полями строки: `[{…}, {…}]`.' ),
			array( 'группа', 'Объект с полями группы: `{…}`.' ),
			array( 'записи сайта', 'Названия или адреса существующих на сайте записей (статей, отзывов, кейсов, сотрудников): `["Название кейса"]` или `"/blog/adres/"`.' ),
			array( 'рубрики сайта', 'Названия существующих рубрик или услуг: `["SEO"]`.' ),
			array( 'страница сайта', 'Адрес страницы сайта: `"/seo/audit/"`.' ),
		);
		$out  = array( '### 6.1. Типы полей', '', '| Тип поля | Как писать в JSON |', '|---|---|' );
		foreach ( $rows as $row ) {
			$out[] = '| ' . $row[0] . ' | ' . $row[1] . ' |';
		}
		$out[] = '';
		return implode( "\n", $out );
	}

	/**
	 * Раздел «Какие блоки где».
	 */
	private static function availability(): string {
		$out   = array( '## 7. Какие блоки в каком типе материала', '', '✓ — блок можно поставить; — — нельзя.', '', '| Блок | Системное название | ' . implode( ' | ', Importer::TYPES ) . ' |', '|---|---|---|---|---|' );
		$lists = array();
		foreach ( array_keys( Importer::TYPES ) as $type ) {
			$lists[ $type ] = Converter::theme_blocks( $type );
		}
		foreach ( self::ordered_blocks() as $name ) {
			$cells = array_map( static fn( $t ) => in_array( $name, $lists[ $t ], true ) ? '✓' : '—', array_keys( Importer::TYPES ) );
			if ( ! in_array( '✓', $cells, true ) ) {
				continue;
			}
			$out[] = '| ' . self::title( $name ) . ' | `' . $name . '` | ' . implode( ' | ', $cells ) . ' |';
		}
		$out[] = '';
		$out[] = 'Страница услуги **начинается** с блока `hero-service` (первый экран: H1 берётся из `# H1`).';
		$out[] = '';
		return implode( "\n", $out );
	}

	/**
	 * Раздел «Справочник блоков»: поля каждого блока.
	 */
	private static function reference(): string {
		$out   = array( '## 8. Справочник блоков', '', 'Для каждого блока: системное название, назначение, где можно поставить, поля JSON. «Обяз.» — обязательное поле.', '' );
		$lists = array();
		foreach ( array_keys( Importer::TYPES ) as $type ) {
			$lists[ $type ] = Converter::theme_blocks( $type );
		}
		foreach ( self::ordered_blocks() as $name ) {
			$where = array();
			foreach ( Importer::TYPES as $type => $label ) {
				if ( in_array( $name, $lists[ $type ], true ) ) {
					$where[] = mb_strtolower( $label );
				}
			}
			if ( ! $where ) {
				continue;
			}
			$type  = \WP_Block_Type_Registry::get_instance()->get_registered( 'trust/' . $name );
			$out[] = '### `' . $name . '` — ' . self::title( $name );
			$out[] = '';
			if ( $type && '' !== (string) $type->description ) {
				$out[] = (string) $type->description;
				$out[] = '';
			}
			$out[] = 'Где: ' . implode( ', ', $where ) . '.' . ( $type && false === ( $type->supports['multiple'] ?? true ) ? ' Один на странице.' : '' );
			$inner = Converter::inner_blocks( $name );
			if ( $inner ) {
				$out[] = '';
				$out[] = 'После JSON — текст внутри блока: ' . implode( ', ', array_map( array( self::class, 'core_label' ), array_filter( $inner, static fn( $b ) => 'core/list-item' !== $b ) ) ) . '.';
			}
			$rows = self::field_rows( Blocks::fields( $name ), '' );
			if ( $rows ) {
				$out[] = '';
				$out[] = '| Поле | Что это | Тип | Обяз. | Значения и ограничения |';
				$out[] = '|---|---|---|---|---|';
				foreach ( $rows as $row ) {
					$out[] = '| ' . implode( ' | ', array_map( array( self::class, 'cell' ), $row ) ) . ' |';
				}
			} else {
				$out[] = '';
				$out[] = 'Полей нет: `::: ' . $name . '` и сразу `:::`.';
			}
			$out[] = '';
		}
		return implode( "\n", $out );
	}

	/**
	 * Строки таблицы полей (вложенные — с путём «строки[].поле»).
	 *
	 * @param array  $fields Поля.
	 * @param string $prefix Путь родителя.
	 * @return array<int, string[]>
	 */
	private static function field_rows( array $fields, string $prefix ): array {
		$rows   = array();
		$by_key = array();
		foreach ( $fields as $field ) {
			$by_key[ $field['key'] ?? '' ] = $field;
		}
		foreach ( $fields as $field ) {
			if ( in_array( $field['type'], array( 'message', 'accordion', 'tab' ), true ) ) {
				continue;
			}
			$path  = $prefix . $field['name'];
			$notes = array();
			if ( ! empty( $field['maxlength'] ) ) {
				/* translators: %d: знаков. */
				$notes[] = sprintf( __( 'до %d знаков', 'trust' ), (int) $field['maxlength'] );
			}
			if ( 'number' === $field['type'] && ( ( isset( $field['min'] ) && '' !== $field['min'] ) || ( isset( $field['max'] ) && '' !== $field['max'] ) ) ) {
				$notes[] = 'от ' . ( $field['min'] ?? '…' ) . ' до ' . ( $field['max'] ?? '…' );
			}
			if ( 'repeater' === $field['type'] ) {
				$notes[] = 'строк: от ' . (int) ( $field['min'] ?? 0 ) . ( ! empty( $field['max'] ) ? ' до ' . (int) $field['max'] : '' );
			}
			if ( in_array( $field['type'], array( 'select', 'radio', 'button_group', 'checkbox' ), true ) ) {
				$notes[] = self::choices_note( $field );
			}
			if ( in_array( $field['type'], array( 'image', 'file' ), true ) && ! empty( $field['mime_types'] ) ) {
				$notes[] = 'форматы: ' . $field['mime_types'] . ( 'image' === $field['type'] ? ', svg' : '' );
			}
			if ( 'relationship' === $field['type'] && ! empty( $field['max'] ) ) {
				$notes[] = 'не больше ' . (int) $field['max'];
			}
			if ( isset( $field['default_value'] ) && '' !== $field['default_value'] && array() !== $field['default_value'] && ! in_array( $field['type'], array( 'repeater', 'group' ), true ) ) {
				$notes[] = 'по умолчанию: `' . ( is_bool( $field['default_value'] ) || in_array( $field['type'], array( 'true_false' ), true ) ? ( $field['default_value'] ? 'true' : 'false' ) : ( is_array( $field['default_value'] ) ? implode( ', ', $field['default_value'] ) : $field['default_value'] ) ) . '`';
			}
			$condition = self::condition( $field, $by_key );
			if ( '' !== $condition ) {
				$notes[] = $condition;
			}
			$label = (string) $field['label'];
			if ( ! empty( $field['instructions'] ) ) {
				$label .= '. ' . wp_strip_all_tags( (string) $field['instructions'] );
			}
			// Обязательное поле со значением по умолчанию блок заполнит сам — для файла оно не обязательно.
			$required = ! empty( $field['required'] ) && ( ! isset( $field['default_value'] ) || '' === $field['default_value'] || array() === $field['default_value'] );
			$rows[]   = array( '`' . $path . '`', $label, self::type_label( $field ), $required ? 'да' : '', implode( '; ', array_filter( $notes ) ) );
			if ( in_array( $field['type'], array( 'repeater', 'group' ), true ) ) {
				$rows = array_merge( $rows, self::field_rows( (array) $field['sub_fields'], $path . ( 'repeater' === $field['type'] ? '[].' : '.' ) ) );
			}
		}
		return $rows;
	}

	/**
	 * Человеческое название типа поля.
	 *
	 * @param array $field Поле.
	 */
	private static function type_label( array $field ): string {
		$multiple = 'checkbox' === $field['type'] || ! empty( $field['multiple'] );
		$map      = array(
			'text'         => 'текст',
			'textarea'     => 'текст в несколько строк',
			'wysiwyg'      => 'текст с оформлением',
			'select'       => $multiple ? 'несколько из списка' : 'выбор',
			'radio'        => 'выбор',
			'button_group' => 'выбор',
			'checkbox'     => 'несколько из списка',
			'true_false'   => 'да / нет',
			'number'       => 'число',
			'date_picker'  => 'дата',
			'link'         => 'ссылка',
			'url'          => 'адрес',
			'email'        => 'email',
			'image'        => 'картинка',
			'file'         => 'файл',
			'repeater'     => 'список строк',
			'group'        => 'группа',
			'relationship' => 'записи сайта',
			'post_object'  => $multiple ? 'записи сайта' : 'запись сайта',
			'taxonomy'     => 'рубрики сайта',
			'page_link'    => 'страница сайта',
		);
		return $map[ $field['type'] ] ?? $field['type'];
	}

	/**
	 * Варианты выбора: «значение — подпись» (длинный список иконок — ссылкой на раздел «Иконки»).
	 *
	 * @param array $field Поле.
	 */
	private static function choices_note( array $field ): string {
		$choices = (array) ( $field['choices'] ?? array() );
		$is_icon = str_contains( (string) ( $field['wrapper']['class'] ?? '' ), 'trust-icon-select' ) && count( Converter::flat_choices( $choices ) ) > 40;
		if ( $is_icon ) {
			$own = $choices[ __( 'Иконки блока', 'trust' ) ] ?? array();
			$own = is_array( $own ) ? $own : array();
			return 'иконка: любая из раздела 9 «Иконки»' . ( $own ? '; иконки блока: ' . implode( ', ', array_map( static fn( $k, $v ) => '`' . $k . '` ' . $v, array_keys( $own ), $own ) ) : '' );
		}
		$flat = Converter::flat_choices( $choices );
		return 'варианты: ' . implode( ', ', array_map( static fn( $k, $v ) => '`' . $k . '` — ' . wp_strip_all_tags( $v ), array_keys( $flat ), $flat ) );
	}

	/**
	 * Условие показа поля («если source = manual»).
	 *
	 * @param array $field  Поле.
	 * @param array $by_key Соседние поля по ключу.
	 */
	private static function condition( array $field, array $by_key ): string {
		$logic = $field['conditional_logic'] ?? array();
		if ( ! is_array( $logic ) || ! $logic ) {
			return '';
		}
		$groups = array();
		foreach ( $logic as $group ) {
			$rules = array();
			foreach ( (array) $group as $rule ) {
				$sibling = $by_key[ $rule['field'] ?? '' ]['name'] ?? '?';
				$op      = $rule['operator'] ?? '==';
				$value   = (string) ( $rule['value'] ?? '' );
				$rules[] = '`' . $sibling . '`' . ( '==empty' === $op ? ' пусто' : ( '!=empty' === $op ? ' заполнено' : ( '!=' === $op ? ' ≠ `' . $value . '`' : ' = `' . $value . '`' ) ) );
			}
			$groups[] = implode( ' и ', $rules );
		}
		return 'работает, если ' . implode( ' или ', $groups );
	}

	/**
	 * Раздел «Иконки».
	 */
	private static function icons(): string {
		$out = array( '## 9. Иконки', '', 'Значение поля «Иконка» — имя иконки (первая колонка).', '' );
		foreach ( Icons::choices() as $group => $list ) {
			$out[] = '**' . $group . ':** ' . implode( ', ', array_map( static fn( $k, $v ) => '`' . $k . '` ' . $v, array_keys( $list ), $list ) ) . '.';
			$out[] = '';
		}
		return implode( "\n", $out );
	}

	/**
	 * Название блока.
	 *
	 * @param string $name Блок.
	 */
	private static function title( string $name ): string {
		$type = \WP_Block_Type_Registry::get_instance()->get_registered( 'trust/' . $name );
		return $type ? (string) $type->title : $name;
	}

	/**
	 * Блоки в порядке групп «плюсика».
	 *
	 * @return string[]
	 */
	private static function ordered_blocks(): array {
		return array_merge( ...array_values( array_map( static fn( $g ) => $g[1], Blocks::GROUPS ) ) );
	}

	/**
	 * Название блока ядра для текста.
	 *
	 * @param string $block Блок ядра.
	 */
	private static function core_label( string $block ): string {
		return array(
			'core/paragraph' => 'абзацы',
			'core/list'      => 'списки',
			'core/heading'   => 'заголовки',
			'core/quote'     => 'цитаты',
			'core/image'     => 'картинки',
			'core/table'     => 'таблицы',
			'core/separator' => 'разделители',
		)[ $block ] ?? $block;
	}

	/**
	 * Ячейка таблицы Markdown (без «|» и переносов).
	 *
	 * @param string $text Текст.
	 */
	private static function cell( string $text ): string {
		return str_replace( array( '|', "\n", "\r" ), array( '\\|', ' ', '' ), trim( $text ) );
	}

	// ===================== Шаблоны =====================

	/**
	 * Шаблон материала: шапка, все элементы текста, все блоки типа с примерами.
	 *
	 * @param string $type Тип материала.
	 */
	private static function template( string $type ): string {
		$label = Importer::TYPES[ $type ];
		$out   = array();
		$out[] = '<!-- Шаблон: ' . mb_strtolower( $label ) . '. Собран автоматически (wp trust import docs). -->';
		$out[] = '<!-- Здесь все варианты текста и все блоки, которые можно поставить в этот тип материала. -->';
		$out[] = '<!-- В настоящем материале оставь только то, что есть в тексте автора, в его порядке; текст — слово в слово. -->';
		$out[] = '<!-- Поля блоков — в «Инструкции», раздел 8. Такие комментарии сайт пропускает. -->';
		$out[] = '---';
		$out[] = 'type: ' . $type;
		$out[] = 'title: SEO title — заголовок для поиска';
		$out[] = 'description: Meta description — описание для поиска.';
		$out[] = 'og_image: kartinka-dlya-socsetej.png';
		if ( 'article' === $type ) {
			$out[] = 'excerpt: Анонс статьи — вводный абзац и текст карточки в блоге.';
			$out[] = 'cover: oblozhka-stati.png';
			$out[] = 'cover_alt: Описание обложки';
		}
		if ( 'answer' === $type ) {
			$out[] = 'asker: Анна';
			$out[] = 'asked_at: 2026-11-03';
		}
		$out[]  = '---';
		$out[]  = '';
		$out[]  = '# Название материала (H1)';
		$out[]  = '';
		$blocks = Converter::theme_blocks( $type );
		if ( 'service' === $type ) {
			$out[] = '<!-- Первый экран услуги — первым блоком, сразу после H1 -->';
			$out[] = self::block_example( 'hero-service' );
			$out[] = '';
		}
		if ( 'answer' === $type ) {
			$out[] = '<!-- question — текст вопроса, как написал спросивший (обязательно) -->';
			$out[] = '::: question';
			$out[] = 'Месяц назад добавили в интернет-магазин новый раздел. В Google страницы уже в поиске, а в Яндексе их почти нет.';
			$out[] = '';
			$out[] = 'С чего начать поиск причины?';
			$out[] = ':::';
			$out[] = '';
		}
		$out[] = '<!-- p — абзац; перенос строки внутри абзаца сохраняется -->';
		$out[] = 'Обычный абзац текста. Внутри текста: **жирный**, *курсив*, [ссылка на страницу](/blog/) и `код`.';
		$out[] = 'Эта строка — перенос внутри того же абзаца.';
		$out[] = '';
		$out[] = 'Второй абзац. Знак звёздочки без курсива — \\*, абзац с числом в начале — 1\\. так.';
		$out[] = '';
		if ( 'answer' !== $type ) {
			$out[] = '<!-- h2 -->';
			$out[] = '## Заголовок H2';
			$out[] = '';
		}
		$out[] = '<!-- h3 -->';
		$out[] = '### Заголовок H3';
		$out[] = '';
		$out[] = '<!-- h4 -->';
		$out[] = '#### Заголовок H4';
		$out[] = '';
		$out[] = '<!-- ul — маркированный список; вложенный — отступ 2 пробела -->';
		$out[] = '- Первый пункт';
		$out[] = '- Второй пункт';
		$out[] = '  - Вложенный пункт';
		$out[] = '- Третий пункт';
		$out[] = '';
		$out[] = '<!-- ol — нумерованный список (шаги); жирное начало — заголовок шага -->';
		$out[] = '1. **Откройте файл** Наберите адрес сайта и /robots.txt.';
		$out[] = '2. **Проверьте строки** Найдите «Disallow: /».';
		$out[] = '';
		$out[] = '<!-- blockquote — цитата -->';
		$out[] = '> Первый абзац цитаты.';
		$out[] = '>';
		$out[] = '> Второй абзац цитаты.';
		$out[] = '';
		$out[] = '<!-- important — цитата «Важно» -->';
		$out[] = '::: important';
		$out[] = 'Главная мысль раздела.';
		$out[] = ':::';
		$out[] = '';
		$out[] = '<!-- table — таблица -->';
		$out[] = '| Директива | Что делает |';
		$out[] = '|---|---|';
		$out[] = '| User-agent | Указывает робота |';
		$out[] = '| Disallow | Запрещает сканировать путь |';
		$out[] = '';
		$out[] = '<!-- table с подписью и первой колонкой-заголовками строк -->';
		$out[] = '::: table';
		$out[] = '{"caption": "Подпись таблицы", "row_headers": true}';
		$out[] = '| Параметр | Значение |';
		$out[] = '|---|---|';
		$out[] = '| Скорость | до 2,5 с |';
		$out[] = ':::';
		$out[] = '';
		$out[] = '<!-- img — картинка в тексте: ![описание](файл "подпись"); описание пусто — из имени файла -->';
		$out[] = '![Схема проверки robots.txt](skhema-proverki.png "Подпись под картинкой")';
		$out[] = '';
		$out[] = '<!-- img — SVG (нарисованный в Claude) -->';
		$out[] = '![](risunok.svg)';
		$out[] = '';
		$out[] = '<!-- hr — разделитель -->';
		$out[] = '---';
		$out[] = '';
		if ( 'service' === $type ) {
			$out[] = '<!-- buttons — кнопки (только страница услуги) -->';
			$out[] = '::: buttons';
			$out[] = '{"buttons": [{"text": "Заказать аудит", "url": "#callback-modal"}, {"text": "Все услуги", "url": "/seo/"}]}';
			$out[] = ':::';
			$out[] = '';
		}
		$out[] = '<!-- ============ Блоки сайта (поля — «Инструкция», раздел 8) ============ -->';
		$out[] = '';
		foreach ( self::ordered_blocks() as $name ) {
			if ( 'hero-service' === $name || ! in_array( $name, $blocks, true ) ) {
				continue;
			}
			$out[] = self::block_example( $name );
			$out[] = '';
		}
		return implode( "\n", $out );
	}

	/**
	 * Пример блока: комментарий с названием, JSON из example.php (картинки — именами файлов).
	 *
	 * @param string $name Блок.
	 */
	private static function block_example( string $name ): string {
		$file   = TRUST_DIR . '/blocks/' . $name . '/example.php';
		$values = is_readable( $file ) ? require $file : array();
		$inner  = $values['inner_blocks'] ?? array();
		unset( $values['inner_blocks'] );
		$fields = Blocks::fields( $name );
		$data   = self::example_values( $fields, (array) $values, $name );
		$out    = array( '<!-- ' . $name . ' — ' . self::title( $name ) . ' -->', '::: ' . $name );
		if ( $data ) {
			$out[] = (string) wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		}
		foreach ( $inner as $block ) {
			$out[] = self::inner_example( $block );
		}
		$out[] = ':::';
		return implode( "\n", $out );
	}

	/**
	 * Вложенный блок примера (список, абзац) — Markdown.
	 *
	 * @param array $block array( имя, атрибуты, вложенные ).
	 */
	private static function inner_example( array $block ): string {
		list( $name, $attrs ) = $block;
		if ( 'core/list' === $name ) {
			$lines = array();
			foreach ( (array) ( $block[2] ?? array() ) as $i => $item ) {
				$lines[] = ( ! empty( $attrs['ordered'] ) ? ( $i + 1 ) . '. ' : '- ' ) . self::markdown( (string) ( $item[1]['content'] ?? '' ) );
			}
			return implode( "\n", $lines );
		}
		return self::markdown( (string) ( $attrs['content'] ?? '' ) );
	}

	/**
	 * Значения примера в виде JSON материала: ссылки — {text, url}, текст с оформлением — Markdown,
	 * картинки и файлы — имена файлов, записи сайта — названия.
	 *
	 * @param array  $fields Поля.
	 * @param array  $values Значения example.php.
	 * @param string $block  Блок (для имён файлов).
	 * @return array
	 */
	private static function example_values( array $fields, array $values, string $block ): array {
		$out = array();
		foreach ( $fields as $field ) {
			$name = $field['name'];
			if ( in_array( $field['type'], array( 'message', 'accordion', 'tab' ), true ) ) {
				continue;
			}
			$has = array_key_exists( $name, $values );
			// Картинки и файлы, которых нет в примере, — показываются именем файла (если поле видно).
			if ( ! $has && in_array( $field['type'], array( 'image', 'file' ), true ) && ( ! empty( $field['required'] ) || empty( $field['conditional_logic'] ) ) ) {
				$types        = array_filter( array_map( static fn( $e ) => strtolower( trim( $e, " .\t" ) ), explode( ',', (string) ( $field['mime_types'] ?? '' ) ) ) );
				$ext          = $types ? (string) reset( $types ) : ( 'image' === $field['type'] ? 'png' : 'pdf' );
				$out[ $name ] = $block . '-' . str_replace( '_', '-', $name ) . '.' . $ext;
				continue;
			}
			if ( ! $has ) {
				continue;
			}
			$value = $values[ $name ];
			switch ( $field['type'] ) {
				case 'link':
					if ( is_array( $value ) ) {
						$link = array(
							'text' => (string) ( $value['title'] ?? '' ),
							'url'  => (string) ( $value['url'] ?? '' ),
						);
						if ( '_blank' === ( $value['target'] ?? '' ) ) {
							$link['new_tab'] = true;
						}
						$value = $link;
					}
					break;
				case 'wysiwyg':
					$value = self::markdown( (string) $value );
					break;
				case 'true_false':
					$value = (bool) $value;
					break;
				case 'image':
				case 'file':
					$value = is_numeric( $value ) && $value ? wp_basename( (string) get_attached_file( (int) $value ) ) : ( is_string( $value ) ? $value : '' );
					break;
				case 'relationship':
				case 'post_object':
					$value = array_values( array_filter( array_map( static fn( $id ) => get_the_title( (int) $id ), (array) $value ) ) );
					$value = 'post_object' === $field['type'] && empty( $field['multiple'] ) ? ( $value[0] ?? '' ) : $value;
					break;
				case 'taxonomy':
					$value = array_values( array_filter( array_map( static fn( $id ) => ( get_term( (int) $id ) instanceof \WP_Term ) ? get_term( (int) $id )->name : '', (array) $value ) ) );
					break;
				case 'date_picker':
					$value = preg_match( '/^(\d{4})(\d{2})(\d{2})$/', (string) $value, $m ) ? $m[1] . '-' . $m[2] . '-' . $m[3] : (string) $value;
					break;
				case 'repeater':
					$value = array_map( static fn( $row ) => self::example_values( (array) $field['sub_fields'], (array) $row, $block ), array_values( (array) $value ) );
					break;
				case 'group':
					$value = self::example_values( (array) $field['sub_fields'], (array) $value, $block );
					break;
			}
			if ( '' === $value || array() === $value || null === $value ) {
				continue;
			}
			$out[ $name ] = $value;
		}
		return $out;
	}

	/**
	 * HTML примера → Markdown (абзацы, списки, жирный, курсив, ссылки, код).
	 *
	 * @param string $html HTML.
	 */
	private static function markdown( string $html ): string {
		$text = $html;
		$text = (string) preg_replace( '~<strong>(.*?)</strong>|<b>(.*?)</b>~su', '**$1$2**', $text );
		$text = (string) preg_replace( '~<em>(.*?)</em>|<i>(.*?)</i>~su', '*$1$2*', $text );
		$text = (string) preg_replace( '~<code>(.*?)</code>~su', '`$1`', $text );
		$text = (string) preg_replace( '~<a [^>]*href="([^"]*)"[^>]*>(.*?)</a>~su', '[$2]($1)', $text );
		$text = (string) preg_replace( '~<li>(.*?)</li>~su', "- $1\n", $text );
		$text = (string) preg_replace( '~</?(ul|ol)>~', "\n", $text );
		$text = (string) preg_replace( '~<br\s*/?>~', "\n", $text );
		$text = (string) preg_replace( '~</p>\s*<p>~', "\n\n", $text );
		$text = wp_strip_all_tags( $text );
		$text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
		return trim( (string) preg_replace( "/\n{3,}/", "\n\n", $text ) );
	}
}
