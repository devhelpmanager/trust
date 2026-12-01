<?php
/**
 * Демо-контент: «Настройки сайта». Заглушки и тексты из макетов
 * (holst-portfolio/Header, Footer; holst-o-nas/Main — контакты).
 *
 * Ключ — имя поля настроек, значение — то, что запишет `wp trust demo import`.
 * {page:адрес} в строке заменяется ссылкой на демо-страницу (например, {page:kontakty}),
 * {page_id:адрес} — её ID (для полей выбора страницы).
 *
 * @package Trust
 */

defined( 'ABSPATH' ) || exit;

return array(
	// Компания.
	'company_brand'        => '[Бренд]',
	'company_tagline'      => 'SEO · сайты · реклама',

	// Контакты.
	'phones'               => array(
		array(
			'number'  => '+1 (000) 000-00-00',
			'label'   => '',
			'is_main' => 1,
		),
	),
	'emails'               => array(
		array(
			'email' => 'hello@example.ru',
			'label' => 'Для вопросов и заявок',
		),
	),
	'telegram'             => '@[brand]',
	'hr_email'             => 'hr@example.ru',
	'hr_telegram'          => '@[brand]_hr',
	'whatsapp'             => '+1 (000) 000-00-00',
	'hours'                => '[Пн–Пт, 10:00–19:00]',
	'address'              => array(
		'city'        => '[Город]',
		'street'      => '[улица, дом]',
		'office'      => '[этаж, офис]',
		'postal_code' => '',
	),
	'directions_transport' => '[Станция], [N] минут пешком',
	'directions_parking'   => '[Где оставить машину: гостевая парковка, въезд с улицы]',
	'directions_note'      => 'Перед визитом позвоните — закажем пропуск в бизнес-центр',
	'yandex_maps_url'      => 'https://yandex.ru/maps/',
	'requisites'           => array(
		array(
			'label' => 'Полное наименование',
			'value' => '[ООО «Название»]',
		),
		array(
			'label' => 'Генеральный директор',
			'value' => '[Имя Фамилия]',
		),
		array(
			'label' => 'ИНН / КПП',
			'value' => '[0000000000] / [000000000]',
		),
		array(
			'label' => 'ОГРН',
			'value' => '[0000000000000]',
		),
		array(
			'label' => 'Юридический адрес',
			'value' => '[Индекс, город, улица, дом]',
		),
		array(
			'label' => 'Почтовый адрес',
			'value' => '[Индекс, город, улица, дом, офис]',
		),
		array(
			'label' => 'Расчётный счёт',
			'value' => '[00000000000000000000]',
		),
		array(
			'label' => 'Банк',
			'value' => '[Название банка]',
		),
		array(
			'label' => 'БИК',
			'value' => '[000000000]',
		),
		array(
			'label' => 'Корр. счёт',
			'value' => '[00000000000000000000]',
		),
	),
	'requisites_card'      => '{file:company-card.pdf|Карточка компании}',
	'gis_url'              => 'https://2gis.ru/',

	// Блоки по умолчанию: ссылка «Закажите технический аудит» в «Оповещении».
	'notice_link'          => array(
		'title'  => 'Закажите технический аудит',
		'url'    => '{page:seo/audit}',
		'target' => '',
	),

	// Подвал.
	'footer_description'   => 'Продвигаем сайты в Яндексе, Google и нейросетях, создаём и сопровождаем сайты, настраиваем контекстную рекламу. Открыто пишем, что входит в каждую услугу.',
	'footer_tags'          => array(
		array( 'label' => 'SEO' ),
		array( 'label' => 'GEO' ),
		array( 'label' => 'Сайты' ),
		array( 'label' => 'Контекстная реклама' ),
		array( 'label' => 'AI' ),
	),
	'footer_contacts_link' => array(
		'title'  => 'Контакты',
		'url'    => '{page:kontakty}',
		'target' => '',
	),
	'footer_legal'         => '© {год} [Юридическое название] · ИНН [0000000000] · ОГРН [0000000000000] · [Юридический адрес]',

	// Блоки по умолчанию: тексты окна звонка — по умолчанию из темы, здесь только страница согласия.
	'consent_page'         => '{page_id:soglasie-na-obrabotku-dannyh}',
	'publish_consent_page' => '{page_id:soglasie-na-rasprostranenie-dannyh}',

	// Cookie и счётчики: тексты плашки — по умолчанию из темы, здесь только страница политики.
	'cookie_policy'        => '{page_id:politika-cookie}',
	// Страница 404: «Куда можно перейти» — разделы из макета portfolio-blog-404/404.html (тексты — по умолчанию из темы).
	'nf_links'             => array(
		array(
			'icon'  => 'home',
			'title' => 'Главная',
			'text'  => 'Всё о нас и наших услугах',
			'link'  => array(
				'title'  => 'Главная',
				'url'    => '{page:glavnaya}',
				'target' => '',
			),
		),
		array(
			'icon'  => 'search',
			'title' => 'SEO-продвижение',
			'text'  => 'Рост трафика из Яндекса и Google',
			'link'  => array(
				'title'  => 'SEO-продвижение',
				'url'    => '{page:seo}',
				'target' => '',
			),
		),
		array(
			'icon'  => 'browser-code',
			'title' => 'Создание сайтов',
			'text'  => 'Сайты, готовые к продвижению',
			'link'  => array(
				'title'  => 'Создание сайтов',
				'url'    => '{page:sozdanie-saytov}',
				'target' => '',
			),
		),
		array(
			'icon'  => 'megaphone',
			'title' => 'Контекстная реклама',
			'text'  => 'Заявки с первых дней',
			'link'  => array(
				'title'  => 'Контекстная реклама',
				'url'    => '{page:kontekstnaya-reklama}',
				'target' => '',
			),
		),
		array(
			'icon'  => 'briefcase',
			'title' => 'Портфолио',
			'text'  => 'Кейсы с цифрами',
			'link'  => array(
				'title'  => 'Портфолио',
				'url'    => '{page:portfolio}',
				'target' => '',
			),
		),
		array(
			'icon'  => 'phone',
			'title' => 'Контакты',
			'text'  => 'Телефон, адрес и форма заявки',
			'link'  => array(
				'title'  => 'Контакты',
				'url'    => '{page:kontakty}',
				'target' => '',
			),
		),
	),
);
