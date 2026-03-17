<?php
session_start();
$pdo = new PDO("mysql:host=localhost;dbname=artgallery;charset=utf8mb4", 'root', '');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$tab = $_GET['tab'] ?? 'paintings';
$action = $_GET['action'] ?? 'list';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (isset($_POST['title']) && preg_match('/\d/', $_POST['title'])) {
            throw new Exception('Название не должно содержать цифры');
        }
        if (isset($_POST['name']) && preg_match('/\d/', $_POST['name'])) {
            throw new Exception('Имя не должно содержать цифры');
        }
        if (isset($_POST['country']) && preg_match('/\d/', $_POST['country'])) {
            throw new Exception('Страна не должна содержать цифры');
        }
        
        $table = ['add_painting' => 'paintings', 'edit_painting' => 'paintings', 'delete_painting' => 'paintings',
                  'add_artist' => 'artists', 'edit_artist' => 'artists', 'delete_artist' => 'artists',
                  'add_category' => 'categories', 'edit_category' => 'categories', 'delete_category' => 'categories'];
        
        foreach ($table as $key => $tbl) {
            if (isset($_POST[$key])) {
                if (strpos($key, 'delete') !== false) {
                    $pdo->prepare("DELETE FROM $tbl WHERE id=?")->execute([$_POST['id']]);
                } elseif (strpos($key, 'painting') !== false) {
                    $image = null;
                    if (isset($_FILES['image']) && $_FILES['image']['error'] === 0) {
                        $image = file_get_contents($_FILES['image']['tmp_name']);
                    }
                    if (strpos($key, 'add') !== false) {
                        $pdo->prepare("INSERT INTO paintings (title, artist_id, category_id, image) VALUES (?,?,?,?)")
                            ->execute([$_POST['title'], $_POST['artist_id'], $_POST['category_id'], $image]);
                    } else {
                        $sql = $image ? "UPDATE paintings SET title=?, artist_id=?, category_id=?, image=? WHERE id=?" 
                                      : "UPDATE paintings SET title=?, artist_id=?, category_id=? WHERE id=?";
                        $params = $image ? [$_POST['title'], $_POST['artist_id'], $_POST['category_id'], $image, $_POST['id']]
                                        : [$_POST['title'], $_POST['artist_id'], $_POST['category_id'], $_POST['id']];
                        $pdo->prepare($sql)->execute($params);
                    }
                } elseif (strpos($key, 'artist') !== false) {
                    $sql = strpos($key, 'add') !== false ? "INSERT INTO artists (name, country) VALUES (?,?)" 
                                                         : "UPDATE artists SET name=?, country=? WHERE id=?";
                    $params = strpos($key, 'add') !== false ? [$_POST['name'], $_POST['country']] 
                                                            : [$_POST['name'], $_POST['country'], $_POST['id']];
                    $pdo->prepare($sql)->execute($params);
                } else {
                    $sql = strpos($key, 'add') !== false ? "INSERT INTO categories (title) VALUES (?)" 
                                                         : "UPDATE categories SET title=? WHERE id=?";
                    $params = strpos($key, 'add') !== false ? [$_POST['title']] : [$_POST['title'], $_POST['id']];
                    $pdo->prepare($sql)->execute($params);
                }
                header("Location: ?tab=$tbl");
                exit;
            }
        }
    } catch (PDOException $e) {
        $error = "Ошибка: " . $e->getMessage();
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

$filter = '';
if ($cf = $_GET['category'] ?? '') $filter .= " AND c.id=" . intval($cf);
if ($af = $_GET['artist'] ?? '') $filter .= " AND a.id=" . intval($af);

$paintings = $pdo->query("SELECT p.*, a.name artist_name, c.title category_title FROM paintings p 
                          JOIN artists a ON p.artist_id=a.id JOIN categories c ON p.category_id=c.id 
                          WHERE 1=1$filter ORDER BY p.id DESC")->fetchAll();
$categories = $pdo->query("SELECT * FROM categories")->fetchAll();
$artists = $pdo->query("SELECT * FROM artists")->fetchAll();
$stats = $pdo->query("SELECT c.title, COUNT(p.id) count FROM categories c 
                      LEFT JOIN paintings p ON c.id=p.category_id GROUP BY c.id, c.title")->fetchAll();

$edit = null;
if ($action === 'edit' && isset($_GET['id'])) {
    $tables = ['paintings' => 'paintings', 'artists' => 'artists', 'categories' => 'categories'];
    if (isset($tables[$tab])) {
        $edit = $pdo->prepare("SELECT * FROM {$tables[$tab]} WHERE id=?")->execute([$_GET['id']]) ? 
                $pdo->query("SELECT * FROM {$tables[$tab]} WHERE id=" . intval($_GET['id']))->fetch() : null;
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Галерея художников</title>
    <style>
        *{margin:0;padding:0;box-sizing:border-box}
        body{font-family:Arial,sans-serif;background:#f5f5f5;padding:20px;line-height:1.6}
        .container{max-width:1200px;margin:0 auto;background:#fff;padding:30px;border:1px solid #ddd}
        h1{color:#333;margin-bottom:30px;font-size:28px}
        h2{color:#333;margin-bottom:15px;font-size:20px}
        .tabs{display:flex;gap:5px;margin-bottom:30px;border-bottom:2px solid #ddd}
        .tab{padding:12px 24px;background:#f5f5f5;border:1px solid #ddd;border-bottom:none;text-decoration:none;color:#666}
        .tab.active{background:#fff;color:#333;font-weight:bold;margin-bottom:-2px}
        .stats,.filters,.form-section{background:#f9f9f9;padding:20px;margin-bottom:30px;border:1px solid #ddd}
        .stats-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:15px}
        .stat-item{padding:10px;border:1px solid #ddd;text-align:center}
        .stat-item strong{display:block;font-size:20px;margin-bottom:5px}
        .filters select{padding:8px;margin-right:10px;border:1px solid #ccc;font-size:14px}
        .btn,.btn-submit{display:inline-block;padding:8px 15px;background:#333;color:#fff;text-decoration:none;border:none;cursor:pointer;font-size:14px}
        .btn-cancel{background:#666;margin-left:10px}
        .gallery{display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:20px;margin-bottom:30px}
        .card{border:1px solid #ddd;background:#fff}
        .card img{width:100%;height:220px;object-fit:cover;display:block}
        .card-info{padding:15px}
        .card-info h3{color:#333;margin-bottom:10px;font-size:18px}
        .card-info p{color:#666;margin-bottom:8px;font-size:14px}
        .category{display:inline-block;background:#eee;padding:4px 10px;font-size:13px;margin-top:10px;border:1px solid #ddd}
        .actions{display:flex;gap:10px;margin-top:15px}
        .actions a,.actions button{flex:1;padding:8px;text-align:center;border:1px solid #ddd;background:#fff;color:#333;cursor:pointer;font-size:13px;text-decoration:none}
        .btn-delete{color:#c00}
        .form-group{margin-bottom:20px}
        .form-group label{display:block;margin-bottom:8px;color:#333;font-weight:bold}
        .form-group input,.form-group select{width:100%;padding:10px;border:1px solid #ccc;font-size:14px}
        table{width:100%;border-collapse:collapse;margin-bottom:30px}
        table th,table td{padding:12px;text-align:left;border:1px solid #ddd}
        table th{background:#f5f5f5;font-weight:bold}
        table tr:hover{background:#f9f9f9}
        .error{background:#ffebee;color:#c00;padding:15px;margin-bottom:20px;border:1px solid #c00}
        .btn-small{padding:5px 10px;font-size:12px;margin-right:5px}
    </style>
</head>
<body>
    <div class="container">
        <h1>Галерея художников</h1>
        <?php if($error):?><div class="error"><?=htmlspecialchars($error)?></div><?php endif?>
        
        <div class="tabs">
            <a href="?tab=paintings" class="tab <?=$tab==='paintings'?'active':''?>">Картины</a>
            <a href="?tab=artists" class="tab <?=$tab==='artists'?'active':''?>">Художники</a>
            <a href="?tab=categories" class="tab <?=$tab==='categories'?'active':''?>">Категории</a>
        </div>
        
        <?php if($tab==='paintings'):?>
            <div class="stats">
                <h3>Статистика по категориям</h3>
                <div class="stats-grid">
                    <?php foreach($stats as $s):?>
                        <div class="stat-item"><strong><?=$s['count']?></strong><span><?=htmlspecialchars($s['title'])?></span></div>
                    <?php endforeach?>
                </div>
            </div>
            
            <div class="filters">
                <form method="GET" style="display:inline">
                    <input type="hidden" name="tab" value="paintings">
                    <select name="category" onchange="this.form.submit()">
                        <option value="">Все категории</option>
                        <?php foreach($categories as $c):?>
                            <option value="<?=$c['id']?>" <?=($cf??'')==$c['id']?'selected':''?>><?=htmlspecialchars($c['title'])?></option>
                        <?php endforeach?>
                    </select>
                    <select name="artist" onchange="this.form.submit()">
                        <option value="">Все художники</option>
                        <?php foreach($artists as $a):?>
                            <option value="<?=$a['id']?>" <?=($af??'')==$a['id']?'selected':''?>><?=htmlspecialchars($a['name'])?></option>
                        <?php endforeach?>
                    </select>
                    <?php if($cf||$af):?><a href="?tab=paintings" class="btn">Сбросить</a><?php endif?>
                </form>
                <a href="?tab=paintings&action=add" class="btn" style="float:right">Добавить картину</a>
                <div style="clear:both"></div>
            </div>
            
            <?php if($action==='add'||$action==='edit'):?>
                <div class="form-section">
                    <h2><?=$action==='add'?'Добавить':'Редактировать'?> картину</h2>
                    <form method="POST" enctype="multipart/form-data">
                        <?php if($action==='edit'):?><input type="hidden" name="id" value="<?=$edit['id']?>"><?php endif?>
                        <div class="form-group">
                            <label>Название</label>
                            <input type="text" name="title" required maxlength="20" pattern="[^0-9]+" title="Название не должно содержать цифры" value="<?=$action==='edit'?htmlspecialchars($edit['title']):''?>">
                        </div>
                        <div class="form-group">
                            <label>Художник</label>
                            <select name="artist_id" required>
                                <option value="">Выберите</option>
                                <?php foreach($artists as $a):?>
                                    <option value="<?=$a['id']?>" <?=($action==='edit'&&$edit['artist_id']==$a['id'])?'selected':''?>><?=htmlspecialchars($a['name'])?> (<?=htmlspecialchars($a['country'])?>)</option>
                                <?php endforeach?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Категория</label>
                            <select name="category_id" required>
                                <option value="">Выберите</option>
                                <?php foreach($categories as $c):?>
                                    <option value="<?=$c['id']?>" <?=($action==='edit'&&$edit['category_id']==$c['id'])?'selected':''?>><?=htmlspecialchars($c['title'])?></option>
                                <?php endforeach?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Изображение</label>
                            <input type="file" name="image" accept="image/*" <?=$action==='add'?'required':''?>>
                        </div>
                        <button type="submit" name="<?=$action==='add'?'add':'edit'?>_painting" class="btn-submit"><?=$action==='add'?'Добавить':'Сохранить'?></button>
                        <a href="?tab=paintings" class="btn btn-cancel">Отмена</a>
                    </form>
                </div>
            <?php endif?>
            
            <div class="gallery">
                <?php foreach($paintings as $p):?>
                    <div class="card">
                        <img src="<?=$p['image']?'data:image/jpeg;base64,'.base64_encode($p['image']):'https://via.placeholder.com/300x250?text=No+Image'?>" alt="<?=htmlspecialchars($p['title'])?>">
                        <div class="card-info">
                            <h3><?=htmlspecialchars($p['title'])?></h3>
                            <p><strong>Художник:</strong> <?=htmlspecialchars($p['artist_name'])?></p>
                            <span class="category"><?=htmlspecialchars($p['category_title'])?></span>
                            <div class="actions">
                                <a href="?tab=paintings&action=edit&id=<?=$p['id']?>">Редактировать</a>
                                <form method="POST" style="flex:1" onsubmit="return confirm('Удалить?')">
                                    <input type="hidden" name="id" value="<?=$p['id']?>">
                                    <button type="submit" name="delete_painting" class="btn-delete">Удалить</button>
                                </form>
                            </div>
                        </div>
                    </div>
                <?php endforeach?>
            </div>
            <?php if(!$paintings):?><p style="text-align:center;color:#666;padding:40px">Картины не найдены</p><?php endif?>
            
        <?php elseif($tab==='artists'):?>
            <div style="margin-bottom:20px"><a href="?tab=artists&action=add" class="btn-submit">Добавить художника</a></div>
            
            <?php if($action==='add'||$action==='edit'):?>
                <div class="form-section">
                    <h2><?=$action==='add'?'Добавить':'Редактировать'?> художника</h2>
                    <form method="POST">
                        <?php if($action==='edit'):?><input type="hidden" name="id" value="<?=$edit['id']?>"><?php endif?>
                        <div class="form-group">
                            <label>Имя</label>
                            <input type="text" name="name" required maxlength="50" pattern="[^0-9]+" title="Имя не должно содержать цифры" value="<?=$action==='edit'?htmlspecialchars($edit['name']):''?>">
                        </div>
                        <div class="form-group">
                            <label>Страна</label>
                            <input type="text" name="country" required maxlength="25" pattern="[^0-9]+" title="Страна не должна содержать цифры" value="<?=$action==='edit'?htmlspecialchars($edit['country']):''?>">
                        </div>
                        <button type="submit" name="<?=$action==='add'?'add':'edit'?>_artist" class="btn-submit"><?=$action==='add'?'Добавить':'Сохранить'?></button>
                        <a href="?tab=artists" class="btn btn-cancel">Отмена</a>
                    </form>
                </div>
            <?php endif?>
            
            <table>
                <thead><tr><th>ID</th><th>Имя</th><th>Страна</th><th>Действия</th></tr></thead>
                <tbody>
                    <?php foreach($artists as $a):?>
                        <tr>
                            <td><?=$a['id']?></td>
                            <td><?=htmlspecialchars($a['name'])?></td>
                            <td><?=htmlspecialchars($a['country'])?></td>
                            <td>
                                <a href="?tab=artists&action=edit&id=<?=$a['id']?>" class="btn-submit btn-small">Редактировать</a>
                                <form method="POST" style="display:inline" onsubmit="return confirm('Удалить?')">
                                    <input type="hidden" name="id" value="<?=$a['id']?>">
                                    <button type="submit" name="delete_artist" class="btn-submit btn-small" style="background:#c00">Удалить</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach?>
                </tbody>
            </table>
            <?php if(!$artists):?><p style="text-align:center;color:#666;padding:40px">Художники не найдены</p><?php endif?>
            
        <?php else:?>
            <div style="margin-bottom:20px"><a href="?tab=categories&action=add" class="btn-submit">Добавить категорию</a></div>
            
            <?php if($action==='add'||$action==='edit'):?>
                <div class="form-section">
                    <h2><?=$action==='add'?'Добавить':'Редактировать'?> категорию</h2>
                    <form method="POST">
                        <?php if($action==='edit'):?><input type="hidden" name="id" value="<?=$edit['id']?>"><?php endif?>
                        <div class="form-group">
                            <label>Название</label>
                            <input type="text" name="title" required maxlength="20" pattern="[^0-9]+" title="Название не должно содержать цифры" value="<?=$action==='edit'?htmlspecialchars($edit['title']):''?>">
                        </div>
                        <button type="submit" name="<?=$action==='add'?'add':'edit'?>_category" class="btn-submit"><?=$action==='add'?'Добавить':'Сохранить'?></button>
                        <a href="?tab=categories" class="btn btn-cancel">Отмена</a>
                    </form>
                </div>
            <?php endif?>
            
            <table>
                <thead><tr><th>ID</th><th>Название</th><th>Картин</th><th>Действия</th></tr></thead>
                <tbody>
                    <?php foreach($categories as $c):
                        $cnt=0;
                        foreach($stats as $s) if($s['title']===$c['title']){$cnt=$s['count'];break;}
                    ?>
                        <tr>
                            <td><?=$c['id']?></td>
                            <td><?=htmlspecialchars($c['title'])?></td>
                            <td><?=$cnt?></td>
                            <td>
                                <a href="?tab=categories&action=edit&id=<?=$c['id']?>" class="btn-submit btn-small">Редактировать</a>
                                <form method="POST" style="display:inline" onsubmit="return confirm('Удалить?')">
                                    <input type="hidden" name="id" value="<?=$c['id']?>">
                                    <button type="submit" name="delete_category" class="btn-submit btn-small" style="background:#c00">Удалить</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach?>
                </tbody>
            </table>
            <?php if(!$categories):?><p style="text-align:center;color:#666;padding:40px">Категории не найдены</p><?php endif?>
        <?php endif?>
    </div>
</body>
</html>