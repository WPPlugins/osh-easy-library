<?php
/** Public interface translations only. Admin remains English / Arabic. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
function elib_public_languages() {
    // Display order is intentional; English remains the default.
    return array(
        'ar' => 'العربية', 'en' => 'English', 'nl' => 'Nederlands',
        'de' => 'Deutsch', 'ur' => 'اردو', 'tr' => 'Türkçe',
        'es' => 'Español', 'fr' => 'Français', 'ru' => 'Русский',
    );
}
function elib_display_dir() {
    return in_array( elib_display_lang(), array( 'ar', 'ur' ), true ) ? 'rtl' : 'ltr';
}
function elib_public_ui_dictionary() {
    return array(
        '%d min read' => array( 'nl' => '%d min leestijd', 'de' => '%d Min. Lesezeit', 'ur' => '%d منٹ مطالعہ', 'tr' => '%d dk okuma', 'es' => '%d min de lectura', 'fr' => '%d min de lecture', 'ru' => '%d мин чтения' ),
        'Author / Source' => array( 'nl' => 'Auteur / Bron', 'de' => 'Autor / Quelle', 'ur' => 'مصنف / ماخذ', 'tr' => 'Yazar / Kaynak', 'es' => 'Autor / Fuente', 'fr' => 'Auteur / Source', 'ru' => 'Автор / Источник' ),
        'Tags' => array( 'nl' => 'Tags', 'de' => 'Schlagwörter', 'ur' => 'ٹیگز', 'tr' => 'Etiketler', 'es' => 'Etiquetas', 'fr' => 'Étiquettes', 'ru' => 'Метки' ),
        'Estimated duration' => array( 'nl' => 'Geschatte duur', 'de' => 'Geschätzte Dauer', 'ur' => 'اندازاً دورانیہ', 'tr' => 'Tahmini süre', 'es' => 'Duración estimada', 'fr' => 'Durée estimée', 'ru' => 'Примерная длительность' ),
        'Close player' => array( 'nl' => 'Speler sluiten', 'de' => 'Player schließen', 'ur' => 'پلیئر بند کریں', 'tr' => 'Oynatıcıyı kapat', 'es' => 'Cerrar reproductor', 'fr' => 'Fermer le lecteur', 'ru' => 'Закрыть проигрыватель' ),
        'Breadcrumbs' => array( 'nl' => 'Navigatiepad', 'de' => 'Brotkrumennavigation', 'ur' => 'صفحے کا راستہ', 'tr' => 'Gezinme yolu', 'es' => 'Ruta de navegación', 'fr' => 'Fil d’Ariane', 'ru' => 'Навигационная цепочка' ),
        'Browse folder' => array( 'nl' => 'Map bekijken', 'de' => 'Ordner öffnen', 'ur' => 'فولڈر دیکھیں', 'tr' => 'Klasörü aç', 'es' => 'Abrir carpeta', 'fr' => 'Ouvrir le dossier', 'ru' => 'Открыть папку' ),
        'Browse folders' => array( 'nl' => 'Mappen bekijken', 'de' => 'Ordner durchsuchen', 'ur' => 'فولڈرز دیکھیں', 'tr' => 'Klasörlere göz at', 'es' => 'Explorar carpetas', 'fr' => 'Parcourir les dossiers', 'ru' => 'Просмотр папок' ),
        'Library navigation' => array( 'nl' => 'Bibliotheeknavigatie', 'de' => 'Bibliotheksnavigation', 'ur' => 'لائبریری نیویگیشن', 'tr' => 'Kütüphane gezintisi', 'es' => 'Navegación de la biblioteca', 'fr' => 'Navigation dans la bibliothèque', 'ru' => 'Навигация по библиотеке' ),
        'Library' => array( 'nl' => 'Bibliotheek', 'de' => 'Bibliothek', 'ur' => 'لائبریری', 'tr' => 'Kütüphane', 'es' => 'Biblioteca', 'fr' => 'Bibliothèque', 'ru' => 'Библиотека' ),
        'Search the library' => array( 'nl' => 'Zoeken in de bibliotheek', 'de' => 'Bibliothek durchsuchen', 'ur' => 'لائبریری میں تلاش کریں', 'tr' => 'Kütüphanede ara', 'es' => 'Buscar en la biblioteca', 'fr' => 'Rechercher dans la bibliothèque', 'ru' => 'Поиск по библиотеке' ),
        'Search the library...' => array( 'nl' => 'Zoeken in de bibliotheek...', 'de' => 'Bibliothek durchsuchen...', 'ur' => 'لائبریری میں تلاش کریں...', 'tr' => 'Kütüphanede ara...', 'es' => 'Buscar en la biblioteca...', 'fr' => 'Rechercher dans la bibliothèque...', 'ru' => 'Поиск по библиотеке...' ),
        'Search' => array( 'nl' => 'Zoeken', 'de' => 'Suchen', 'ur' => 'تلاش کریں', 'tr' => 'Ara', 'es' => 'Buscar', 'fr' => 'Rechercher', 'ru' => 'Поиск' ),
        'Search within' => array( 'nl' => 'Zoekbereik', 'de' => 'Suchbereich', 'ur' => 'تلاش کا دائرہ', 'tr' => 'Arama kapsamı', 'es' => 'Ámbito de búsqueda', 'fr' => 'Portée de la recherche', 'ru' => 'Область поиска' ),
        'Entire library' => array( 'nl' => 'Hele bibliotheek', 'de' => 'Gesamte Bibliothek', 'ur' => 'پوری لائبریری', 'tr' => 'Tüm kütüphane', 'es' => 'Toda la biblioteca', 'fr' => 'Toute la bibliothèque', 'ru' => 'Вся библиотека' ),
        'Current folder and subfolders' => array( 'nl' => 'Huidige map en submappen', 'de' => 'Aktueller Ordner und Unterordner', 'ur' => 'موجودہ فولڈر اور ذیلی فولڈرز', 'tr' => 'Geçerli klasör ve alt klasörler', 'es' => 'Carpeta actual y subcarpetas', 'fr' => 'Dossier actuel et sous-dossiers', 'ru' => 'Текущая папка и вложенные' ),
        'Current article' => array( 'nl' => 'Huidig artikel', 'de' => 'Aktueller Artikel', 'ur' => 'موجودہ مضمون', 'tr' => 'Geçerli makale', 'es' => 'Artículo actual', 'fr' => 'Article actuel', 'ru' => 'Текущая статья' ),
        'Copy' => array( 'nl' => 'Kopiëren', 'de' => 'Kopieren', 'ur' => 'کاپی کریں', 'tr' => 'Kopyala', 'es' => 'Copiar', 'fr' => 'Copier', 'ru' => 'Копировать' ),
        'Print' => array( 'nl' => 'Afdrukken', 'de' => 'Drucken', 'ur' => 'پرنٹ کریں', 'tr' => 'Yazdır', 'es' => 'Imprimir', 'fr' => 'Imprimer', 'ru' => 'Печать' ),
        'Listen to article' => array( 'nl' => 'Artikel beluisteren', 'de' => 'Artikel anhören', 'ur' => 'مضمون سنیں', 'tr' => 'Makaleyi dinle', 'es' => 'Escuchar el artículo', 'fr' => 'Écouter l’article', 'ru' => 'Прослушать статью' ),
        'Listen' => array( 'nl' => 'Luisteren', 'de' => 'Anhören', 'ur' => 'سنیں', 'tr' => 'Dinle', 'es' => 'Escuchar', 'fr' => 'Écouter', 'ru' => 'Слушать' ),
        'Play / Resume' => array( 'nl' => 'Afspelen / hervatten', 'de' => 'Abspielen / Fortsetzen', 'ur' => 'چلائیں / جاری رکھیں', 'tr' => 'Oynat / sürdür', 'es' => 'Reproducir / reanudar', 'fr' => 'Lire / reprendre', 'ru' => 'Воспроизвести / продолжить' ),
        'Pause / Resume' => array( 'nl' => 'Pauzeren / hervatten', 'de' => 'Pause / Fortsetzen', 'ur' => 'وقفہ / جاری رکھیں', 'tr' => 'Duraklat / sürdür', 'es' => 'Pausar / reanudar', 'fr' => 'Pause / reprendre', 'ru' => 'Пауза / продолжить' ),
        'Pause' => array( 'nl' => 'Pauzeren', 'de' => 'Pause', 'ur' => 'وقفہ', 'tr' => 'Duraklat', 'es' => 'Pausar', 'fr' => 'Pause', 'ru' => 'Пауза' ),
        'Resume' => array( 'nl' => 'Hervatten', 'de' => 'Fortsetzen', 'ur' => 'جاری رکھیں', 'tr' => 'Sürdür', 'es' => 'Reanudar', 'fr' => 'Reprendre', 'ru' => 'Продолжить' ),
        'Stop' => array( 'nl' => 'Stoppen', 'de' => 'Stopp', 'ur' => 'روکیں', 'tr' => 'Durdur', 'es' => 'Detener', 'fr' => 'Arrêter', 'ru' => 'Остановить' ),
        'Speed' => array( 'nl' => 'Snelheid', 'de' => 'Geschwindigkeit', 'ur' => 'رفتار', 'tr' => 'Hız', 'es' => 'Velocidad', 'fr' => 'Vitesse', 'ru' => 'Скорость' ),
        'Reading speed' => array( 'nl' => 'Voorleessnelheid', 'de' => 'Lesegeschwindigkeit', 'ur' => 'پڑھنے کی رفتار', 'tr' => 'Okuma hızı', 'es' => 'Velocidad de lectura', 'fr' => 'Vitesse de lecture', 'ru' => 'Скорость чтения' ),
        'Approximate reading position' => array( 'nl' => 'Geschatte leespositie', 'de' => 'Ungefähre Leseposition', 'ur' => 'پڑھنے کی اندازاً جگہ', 'tr' => 'Yaklaşık okuma konumu', 'es' => 'Posición de lectura aproximada', 'fr' => 'Position de lecture approximative', 'ru' => 'Примерная позиция чтения' ),
        'Seek approximately by paragraph' => array( 'nl' => 'Ongeveer per alinea vooruitgaan', 'de' => 'Ungefähr absatzweise springen', 'ur' => 'پیراگراف کے لحاظ سے آگے بڑھیں', 'tr' => 'Paragraflar arasında yaklaşık atla', 'es' => 'Saltar aproximadamente por párrafos', 'fr' => 'Avancer approximativement par paragraphe', 'ru' => 'Примерный переход по абзацам' ),
        'Article tabs' => array( 'nl' => 'Artikeltabbladen', 'de' => 'Artikelregister', 'ur' => 'مضمون کے ٹیبز', 'tr' => 'Makale sekmeleri', 'es' => 'Pestañas del artículo', 'fr' => 'Onglets de l’article', 'ru' => 'Вкладки статьи' ),
        'Copied' => array( 'nl' => 'Gekopieerd', 'de' => 'Kopiert', 'ur' => 'کاپی ہو گیا', 'tr' => 'Kopyalandı', 'es' => 'Copiado', 'fr' => 'Copié', 'ru' => 'Скопировано' ),
        'Unable to copy automatically' => array( 'nl' => 'Automatisch kopiëren mislukt', 'de' => 'Automatisches Kopieren nicht möglich', 'ur' => 'خودکار کاپی نہیں ہو سکی', 'tr' => 'Otomatik kopyalanamadı', 'es' => 'No se pudo copiar automáticamente', 'fr' => 'Impossible de copier automatiquement', 'ru' => 'Не удалось скопировать автоматически' ),
        'Previous' => array( 'nl' => 'Vorige', 'de' => 'Zurück', 'ur' => 'پچھلا', 'tr' => 'Önceki', 'es' => 'Anterior', 'fr' => 'Précédent', 'ru' => 'Назад' ),
        'Next' => array( 'nl' => 'Volgende', 'de' => 'Weiter', 'ur' => 'اگلا', 'tr' => 'Sonraki', 'es' => 'Siguiente', 'fr' => 'Suivant', 'ru' => 'Далее' ),
        'Clear' => array( 'nl' => 'Wissen', 'de' => 'Löschen', 'ur' => 'صاف کریں', 'tr' => 'Temizle', 'es' => 'Borrar', 'fr' => 'Effacer', 'ru' => 'Очистить' ),
        'No matches in this article.' => array( 'nl' => 'Geen overeenkomsten in dit artikel.', 'de' => 'Keine Treffer in diesem Artikel.', 'ur' => 'اس مضمون میں کوئی نتیجہ نہیں ملا۔', 'tr' => 'Bu makalede eşleşme bulunamadı.', 'es' => 'No hay coincidencias en este artículo.', 'fr' => 'Aucune correspondance dans cet article.', 'ru' => 'В этой статье совпадений нет.' ),
        'Listening is unavailable on this device.' => array( 'nl' => 'Voorlezen is niet beschikbaar op dit apparaat.', 'de' => 'Vorlesen ist auf diesem Gerät nicht verfügbar.', 'ur' => 'اس آلے پر سننے کی سہولت دستیاب نہیں۔', 'tr' => 'Bu cihazda sesli okuma kullanılamıyor.', 'es' => 'La lectura en voz alta no está disponible en este dispositivo.', 'fr' => 'La lecture audio n’est pas disponible sur cet appareil.', 'ru' => 'Озвучивание недоступно на этом устройстве.' ),
        'Unable to play this text with an available voice.' => array( 'nl' => 'Deze tekst kan niet worden voorgelezen met een beschikbare stem.', 'de' => 'Dieser Text kann mit den vorhandenen Stimmen nicht vorgelesen werden.', 'ur' => 'دستیاب آواز کے ساتھ یہ متن پڑھا نہیں جا سکا۔', 'tr' => 'Bu metin kullanılabilir bir sesle okunamadı.', 'es' => 'No se puede leer este texto con las voces disponibles.', 'fr' => 'Impossible de lire ce texte avec une voix disponible.', 'ru' => 'Не удалось озвучить текст доступным голосом.' ),
        'No Arabic voice is available on this device. Install an Arabic voice and try again.' => array( 'nl' => 'Op dit apparaat is geen Arabische stem beschikbaar. Installeer een Arabische stem en probeer het opnieuw.', 'de' => 'Auf diesem Gerät ist keine arabische Stimme verfügbar. Installieren Sie eine arabische Stimme und versuchen Sie es erneut.', 'ur' => 'اس آلے پر عربی آواز دستیاب نہیں۔ عربی آواز انسٹال کر کے دوبارہ کوشش کریں۔', 'tr' => 'Bu cihazda Arapça ses yok. Arapça bir ses yükleyip yeniden deneyin.', 'es' => 'No hay una voz árabe disponible en este dispositivo. Instala una y vuelve a intentarlo.', 'fr' => 'Aucune voix arabe n’est disponible sur cet appareil. Installez-en une, puis réessayez.', 'ru' => 'На устройстве нет арабского голоса. Установите его и повторите попытку.' ),
        'No compatible voice is available for this language.' => array( 'nl' => 'Geen geschikte stem beschikbaar voor deze taal.', 'de' => 'Keine passende Stimme für diese Sprache verfügbar.', 'ur' => 'اس زبان کے لیے موزوں آواز دستیاب نہیں۔', 'tr' => 'Bu dil için uygun ses bulunamadı.', 'es' => 'No hay una voz compatible con este idioma.', 'fr' => 'Aucune voix compatible avec cette langue.', 'ru' => 'Для этого языка нет подходящего голоса.' ),
        'The selected folder does not belong to this library.' => array( 'nl' => 'De gekozen map hoort niet bij deze bibliotheek.', 'de' => 'Der ausgewählte Ordner gehört nicht zu dieser Bibliothek.', 'ur' => 'منتخب فولڈر اس لائبریری سے تعلق نہیں رکھتا۔', 'tr' => 'Seçilen klasör bu kütüphaneye ait değil.', 'es' => 'La carpeta seleccionada no pertenece a esta biblioteca.', 'fr' => 'Le dossier sélectionné n’appartient pas à cette bibliothèque.', 'ru' => 'Выбранная папка не относится к этой библиотеке.' ),
        'The selected folder could not be found.' => array( 'nl' => 'De gekozen map is niet gevonden.', 'de' => 'Der ausgewählte Ordner wurde nicht gefunden.', 'ur' => 'منتخب فولڈر نہیں ملا۔', 'tr' => 'Seçilen klasör bulunamadı.', 'es' => 'No se encontró la carpeta seleccionada.', 'fr' => 'Le dossier sélectionné est introuvable.', 'ru' => 'Выбранная папка не найдена.' ),
        'Search results' => array( 'nl' => 'Zoekresultaten', 'de' => 'Suchergebnisse', 'ur' => 'تلاش کے نتائج', 'tr' => 'Arama sonuçları', 'es' => 'Resultados de búsqueda', 'fr' => 'Résultats de recherche', 'ru' => 'Результаты поиска' ),
        'Folder' => array( 'nl' => 'Map', 'de' => 'Ordner', 'ur' => 'فولڈر', 'tr' => 'Klasör', 'es' => 'Carpeta', 'fr' => 'Dossier', 'ru' => 'Папка' ),
        'Article' => array( 'nl' => 'Artikel', 'de' => 'Artikel', 'ur' => 'مضمون', 'tr' => 'Makale', 'es' => 'Artículo', 'fr' => 'Article', 'ru' => 'Статья' ),
        'No matching results.' => array( 'nl' => 'Geen overeenkomende resultaten.', 'de' => 'Keine passenden Ergebnisse.', 'ur' => 'کوئی متعلقہ نتیجہ نہیں ملا۔', 'tr' => 'Eşleşen sonuç bulunamadı.', 'es' => 'No se encontraron resultados.', 'fr' => 'Aucun résultat correspondant.', 'ru' => 'Ничего не найдено.' ),
        'This folder is empty.' => array( 'nl' => 'Deze map is leeg.', 'de' => 'Dieser Ordner ist leer.', 'ur' => 'یہ فولڈر خالی ہے۔', 'tr' => 'Bu klasör boş.', 'es' => 'Esta carpeta está vacía.', 'fr' => 'Ce dossier est vide.', 'ru' => 'Эта папка пуста.' ),
    );
}
function elib_front_t( $english, $arabic ) {
    $lang = elib_display_lang();
    if ( $lang === 'ar' ) { return $arabic; }
    if ( $lang === 'en' ) { return $english; }
    static $labels = null;
    if ( $labels === null ) { $labels = elib_public_ui_dictionary(); }
    return isset( $labels[$english][$lang] ) ? $labels[$english][$lang] : $english;
}
