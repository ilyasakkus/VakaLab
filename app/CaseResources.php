<?php
declare(strict_types=1);

final class CaseResources {
    public const FILE_LIMIT = 8 * 1024 * 1024;
    private const TYPES = [
        'pdf'=>'application/pdf', 'doc'=>'application/msword',
        'docx'=>'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'ppt'=>'application/vnd.ms-powerpoint', 'pptx'=>'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'xls'=>'application/vnd.ms-excel', 'xlsx'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'txt'=>'text/plain', 'png'=>'image/png', 'jpg'=>'image/jpeg', 'jpeg'=>'image/jpeg'
    ];

    private static function storeUpload(Db $db,string $caseId,array $upload): array {
        $error=$upload['error']??UPLOAD_ERR_NO_FILE;
        demand(!in_array($error,[UPLOAD_ERR_INI_SIZE,UPLOAD_ERR_FORM_SIZE],true),'Dosya sunucunun yükleme sınırını aşıyor.',413);
        demand($error===UPLOAD_ERR_OK && is_uploaded_file($upload['tmp_name']),'Dosya yüklenemedi. Lütfen yeniden seçin.');
        $path=$upload['tmp_name'];
        $size=filesize($path);
        demand($size>0 && $size<=self::FILE_LIMIT,'Kaynak dosyası boş veya 8 MB sınırını aşıyor.',413);
        $name=basename(str_replace('\\','/',$upload['name']));
        demand(strlen($name)<=255 && preg_match('/^[^\p{C}]+$/u',$name)===1,'Dosya adı geçersiz.');
        $ext=strtolower(pathinfo($name,PATHINFO_EXTENSION));
        demand(isset(self::TYPES[$ext]),'Bu dosya türü desteklenmiyor.');
        $bytes=file_get_contents($path);
        demand($bytes!==false,'Kaynak dosyası okunamadı.');
        $valid=match($ext){
            'pdf'=>str_starts_with($bytes,'%PDF-'),
            'png'=>str_starts_with($bytes,"\x89PNG\r\n\x1a\n"),
            'jpg','jpeg'=>str_starts_with($bytes,"\xff\xd8\xff"),
            'doc','ppt','xls'=>str_starts_with($bytes,"\xd0\xcf\x11\xe0\xa1\xb1\x1a\xe1"),
            'txt'=>!str_contains($bytes,"\0") && preg_match('//u',$bytes)===1,
            default=>self::officeDocument($path,$ext)
        };
        demand($valid,'Dosyanın içeriği seçilen dosya türüyle eşleşmiyor.');
        $file=['file_id'=>uid(),'filename'=>$name,'mime'=>self::TYPES[$ext]];
        $insert=$db->pdo->prepare('INSERT INTO case_resource_files (id,case_id,filename,mime,content) VALUES (?,?,?,?,?)');
        foreach([$file['file_id'],$caseId,$name,$file['mime']] as $i=>$value)$insert->bindValue($i+1,$value);
        $insert->bindValue(5,$bytes,PDO::PARAM_LOB);
        $insert->execute();
        return $file;
    }

    private static function officeDocument(string $path,string $ext): bool {
        $parts=['docx'=>'word/document.xml','pptx'=>'ppt/presentation.xml','xlsx'=>'xl/workbook.xml'];
        $zip=new ZipArchive();
        if($zip->open($path)!==true)return false;
        try{return $zip->locateName('[Content_Types].xml')!==false && $zip->locateName($parts[$ext])!==false;}
        finally{$zip->close();}
    }

    // The files and the version that references them are saved in the same transaction.
    public static function prepare(Db $db,string $caseId,array $materials,array $uploads): array {
        $items=$materials['items']??[];
        demand(is_array($items),'Kaynak listesi geçersiz.');
        $clean=[];
        foreach($items as $item){
            demand(is_array($item),'Kaynak geçersiz.');
            $title=trim((string)($item['title']??''));
            $entry=['id'=>(string)($item['id']??uid()),'title'=>$title,'desc'=>(string)($item['desc']??'')];
            if(isset($item['upload'])){
                $key=$item['upload'];
                demand(is_string($key) && isset($uploads[$key]),'Kaynak dosyası alınamadı. Dosyayı yeniden seçin veya sunucunun yükleme sınırını kontrol edin.');
                $entry+=self::storeUpload($db,$caseId,$uploads[$key]);
                unset($uploads[$key]);
            }elseif(isset($item['file_id'])){
                $file=$db->one('SELECT id file_id,filename,mime FROM case_resource_files WHERE id=? AND case_id=?',[$item['file_id'],$caseId]);
                demand((bool)$file,'Dosya bu vakaya ait değil.',403);
                $entry+=$file;
            }else{
                $url=trim((string)($item['url']??''));
                if($url!=='' && !preg_match('~^[a-z][a-z0-9+.-]*:~i',$url))$url='https://'.$url;
                demand(preg_match('~^https?://~i',$url)===1 && is_string(parse_url($url,PHP_URL_HOST)) && !preg_match('/[\x00-\x20\x7f\\\\]/',$url),'Kaynak için geçerli bir HTTP veya HTTPS bağlantısı girin.');
                $entry['url']=$url;
                if(!empty($item['pdf']))$entry['pdf']=true;
            }
            if($entry['title']==='')$entry['title']=$entry['filename']??$entry['url'];
            $clean[]=$entry;
        }
        demand(!$uploads,'Kaynak dosyalarını yeniden seçin.');
        $materials['items']=$clean;
        return $materials;
    }

    public static function forApplication(App $app,array $user,string $appId,string $fileId): array {
        $a=$app->access($user,$appId);
        $version=$app->caseVersion($a);
        $items=obj($version['materials']?:'{}')['items']??[];
        demand(in_array($fileId,array_column($items,'file_id'),true),'Kaynak bulunamadı.',404);
        $file=$app->db->one('SELECT filename,mime,content FROM case_resource_files WHERE id=?',[$fileId]);
        demand((bool)$file,'Kaynak bulunamadı.',404);
        return $file;
    }
}
