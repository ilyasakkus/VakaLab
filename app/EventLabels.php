<?php
declare(strict_types=1);
// Export descriptions only: original event codes and measurements remain unchanged.
final class EventLabels {
    public const TYPES = [
        'section_open'=>['Bölüm açıldı','Gezinme','Bir çalışma bölümü açıldı; içeriğin okunduğunu göstermez.'],
        'field_focus'=>['Giriş alanına odaklanıldı','Alan etkileşimi','Bir metin veya seçim alanı odak aldı; veri değişmiş olmayabilir.'],
        'text_changed'=>['Yanıt metni değişti','Alan etkileşimi','Yanıt alanında metin düzenleme gözlendi.'],
        'profile_changed'=>['Profil veya güven seçimi değişti','Alan etkileşimi','Profil, nihai güven ya da nihai algılanan ciddiyet alanındaki seçim değişti.'],
        'question_changed'=>['Soru taslağı değişti','Alan etkileşimi','AI için yazılan soru taslağı değişti; mesajın gönderildiği anlamına gelmez.'],
        'copy'=>['Kopyalama gözlendi','Alan etkileşimi','Uygulama içinde kopyalama olayı gözlendi.'],
        'paste'=>['Yapıştırma gözlendi','Alan etkileşimi','Uygulama içinde yapıştırma olayı gözlendi.'],
        'scroll'=>['Sohbet kaydırıldı','Gezinme','Sohbet alanı kaydırıldı; mesajın okunduğunu göstermez.'],
        'visibility'=>['Sayfa görünürlüğü değişti','Teknik durum','Sayfanın görünür veya arka planda olma durumu değişti.'],
        'focus'=>['Pencere odağı değişti','Teknik durum','Pencere odak aldı veya kaybetti; dikkatin ölçümü değildir.'],
        'heartbeat'=>['Periyodik durum kaydı','Teknik durum','Yapılandırılan aralıkla alınan durum gözlemi; kullanıcı eylemi veya okuma kanıtı değildir.'],
        'offline'=>['Çevrimdışı durumu bildirildi','Teknik durum','Tarayıcı çevrimdışı durumu bildirdi.'],
        'online'=>['Çevrimiçi durumu bildirildi','Teknik durum','Tarayıcı çevrimiçi durumu bildirdi; sunucuya erişim garantisi değildir.'],
        'recovered'=>['Taslak kurtarıldı','Teknik durum','Aynı hesap ve çalışma için saklanan sekme taslağı kurtarıldı.'],
        'response_visible'=>['AI yanıtının gelişi kaydedildi','Yanıt durumu','Tam AI yanıtı geldi; ilgili bölüm ve sayfa görünürlüğü ayrıca değerlendirilir, okunma kanıtı değildir.'],
        'page_exit'=>['Sayfadan çıkış gözlendi','Teknik durum','Tarayıcının bildirebildiği sayfadan çıkış olayı; tüm çıkışların kaydı garanti edilmez.'],
        'section_leave'=>['Çalışma ekranından ayrıldı','Gezinme','Vakalarım ekranına dönüş veya çıkışla mevcut bölüm ziyareti kapandı.'],
        'workflow_confirmed'=>['Yanıtlar kesinleştirildi','Teslim durumu','Başlangıcın kesinleşmesi veya son teslimin sunucuda başarıyla kaydedilmesi doğrulandı.'],
        'message_send'=>['AI mesajı gönderimi başlatıldı','Mesaj durumu','AI isteğinin gönderilme girişimi kaydedildi; başarı ve soru amacı sunucu isteğiyle eşleştirilerek belirlenir.'],
        'forum_posted'=>['Forum gönderimi bildirildi','Tartışma','Tarayıcı bir forum mesajı gönderiminin tamamlandığını bildirdi; doğrulanmış gönderim forum_posts ve sunucu işlem kaydıyla eşleştirilir. phase aşamayı, parent_id yanıt verilen mesajı belirtir.'],
        'app_presence'=>['Uygulama durumu değişti','Gezinme','Uygulamadan ayrılma veya uygulamaya dönüş kaydı.'],
        'forum_open'=>['Forum görüntülendi','Tartışma','Forum verileri ekrana yüklendi; mesajların okunduğunu göstermez.'],
        'forum_focus'=>['Forum editörüne odaklanıldı','Tartışma','Ortak forum mesaj editörü odak aldı; mesaj gönderildiği anlamına gelmez.'],
        'forum_draft_changed'=>['Forum taslağı değişti','Tartışma','Gönderilmemiş forum taslağında metin veya biçim değişikliği gözlendi; taslak metni olay kaydına eklenmez.'],
        'forum_reply_selected'=>['Forumda yanıt hedefi seçildi','Tartışma','Yanıt yazılacak mesaj seçildi; yanıtın gönderildiğini göstermez.'],
        'forum_reply_cancelled'=>['Forumda yanıt hedefi kaldırıldı','Tartışma','Yanıt hedefi kaldırıldı; daha önce gönderilmiş bir mesajın silinmesi değildir.'],
        'forum_message_visible'=>['Forum mesaj kartı görünür oldu','Tartışma','Odaklı sayfada mesaj kartının en az 40 pikseli en az 1 saniye görünür gözlendi. Okunduğunu veya Passive/Interactive katılımı kanıtlamaz.'],
        'material_click'=>['Ders kaynağına tıklandı','Ders Kaynakları','Öğrenci ek ders materyali veya harici bağlantıya tıkladı.'],
        'video_play'=>['Video oynatıldı','Ders Kaynakları','Ders anlatım videosu oynatılmaya başlandı.'],
        'video_pause'=>['Video duraklatıldı','Ders Kaynakları','Ders anlatım videosu duraklatıldı veya izleme durumu güncellendi.'],
        'video_ended'=>['Video tamamlandı','Ders Kaynakları','Ders anlatım videosu sonuna kadar izlendi.'],
        'quiz_view'=>['Quiz görüntülendi','Quiz','Öğrenci quiz sorularını ve seçeneklerini görüntüledi.'],
        'quiz_answer'=>['Quiz sorusu yanıtlandı','Quiz','Öğrenci quiz sorusunda seçenek işaretledi veya değiştirdi.'],
        'quiz_submit'=>['Quiz tamamlandı','Quiz','Öğrenci quiz yanıtlarını kaydetti / tamamladı.'],
    ];
    public const SECTIONS = ['materials'=>'Ders kaynakları','quiz'=>'Quiz','case'=>'Vaka metni','profile'=>'Vaka profili','initial'=>'Başlangıç değerlendirmesi','ai'=>'AI sohbeti','final'=>'Nihai değerlendirme','evaluation'=>'Nihai değerlendirme','reflection'=>'Yansıtma','confirm'=>'Son teslim','outside'=>'Vaka sekmesi etkin değil','away'=>'Vaka dışında'];
    public static function sections(bool $forum=false): array {return $forum?array_replace(self::SECTIONS,['initial'=>'Genel Tartışma Forumu (Önce)','final'=>'Genel Tartışma Forumu (Sonra)']):self::SECTIONS;}
    public static function describe(array $event,bool $forum=false): array {
        [$name,$category,$description] = self::TYPES[$event['type']] ?? ['Tanımlanmamış olay','Tanımlanmamış','Özgün olay kodunu inceleyin.'];
        $p=(is_array($event['payload']??null)?$event['payload']:(json_decode($event['payload']??'{}',true)?:[]));
        if($event['type']==='material_click'&&!empty($p['title'])){$name='Ders kaynağına tıklandı: '.$p['title'];}
        if($event['type']==='video_play'&&isset($p['time'])){$description='Ders videosu oynatılıyor (Saniye: '.round((float)$p['time'],1).').';}
        if($event['type']==='video_pause'&&isset($p['time'])){$description='Ders videosu duraklatıldı (Saniye: '.round((float)$p['time'],1).').';}
        if($event['type']==='quiz_answer'&&isset($p['question_index'])){$name='Quiz sorusu yanıtlandı (Soru '.((int)$p['question_index']+1).')';}
        if($event['type']==='app_presence'){$name=($p['app_active']??false)?'Vaka sekmesi yeniden etkin':'Vaka sekmesi etkinliğini kaybetti';$description=($p['app_active']??false)?'Bölüm süresi yeniden başladı.':'Sayfa gizli veya pencere odaksız; vaka sekmesi yeniden etkin olana kadar bölüm süresi durur.';}
        if($event['type']==='section_open'&&!empty($p['locked'])){$name=$event['section']==='ai'?'Kilitli AI bölümünü görüntüleme':'Kilitli bölüm görüntüleme';$description='İstenen bölüm kilitliydi; erişim denemesi kaydedildi.';}
        if($forum&&$event['type']==='workflow_confirmed'&&($p['kind']??'')==='initial'){$name='AI öncesi tartışma tamamlandı';$description='Öğrencinin Önce katkıları ve vaka profili kesinleşti; bireysel AI sohbeti açıldı.';}
        if(str_starts_with($event['type'],'forum_')&&in_array($p['phase']??null,['before','after'],true))$name.=' ('.($p['phase']==='before'?'Önce':'Sonra').')';
        return $event + ['type_tr'=>$name,'section_tr'=>self::sections($forum)[$event['section']] ?? 'Tanımlanmamış bölüm','event_category'=>$category,'event_description'=>$description];
    }
    public static function dictionary(): array {
        $rows = [
            ['field'=>'events.app_id','meaning'=>'Süreç örneği: bir öğrencinin bir vaka çalışması. Aynı app_id olayları aynı süreçte birleştirir.'],
            ['field'=>'events.type / type_tr','meaning'=>'type değişmeyen olay kodu; type_tr Türkçe olay adı. Teknik durum kayıtları ayrı filtrelenebilir; tüm satırlar kullanıcı eylemi değildir.'],
            ['field'=>'events.section / section_tr','meaning'=>'section bölüm kodu; section_tr Türkçe bölüm adı.'],
            ['field'=>'events.event_category / event_description','meaning'=>'Olay grubu ve Türkçe açıklaması. Açıklamalar gözlem sınırlarını belirtir, düşünme/okuma çıkarımı yapmaz.'],
            ['field'=>'events.client_at / received_at / client_seq','meaning'=>'client_at istemci UTC zamanı, received_at sunucuya ulaşma UTC zamanı. Gecikmeli gönderim olabilir; client_seq aynı sekme/oturumda sıra kontrolüdür. İstemci saatinin doğruluğu garanti edilmez.'],
        ];
        foreach (self::TYPES as $code=>[$name,$category,$description]) $rows[] = ['field'=>'events.type.'.$code,'meaning'=>$name.' · '.$category.' · '.$description];
        foreach (self::SECTIONS as $code=>$name) $rows[] = ['field'=>'events.section.'.$code,'meaning'=>$name.(in_array($code,['initial','final'],true)?' (response_mode=forum için: '.self::sections(true)[$code].')':'')];
        return $rows;
    }
}
