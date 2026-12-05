<?php
// Трейт для даты создания
trait Timestampable {
    public $createdAt;

    public function initTimestamp() {
        $this->createdAt = date("d.m.Y H:i");
    }
}

// Интерфейс для вывода на страницу
interface Renderable {
    public function render();
}

// Обычный пользователь
class User {
    public $name;

    public function __construct($name) {
        // Если имя пустое — ставим "Гость"
        $this->name = trim($name) !== "" ? trim($name) : "Гость";
    }

    public function getRole() { return "Автор"; }
    public function canDelete() { return false; }
}

// Администратор (наследует от User)
class Admin extends User {
    public function getRole() { return "Администратор"; }
    public function canDelete() { return true; }
}

// Комментарий к посту
class Comment implements Renderable {
    use Timestampable;

    public $author;
    public $text;

    public function __construct($author, $text) {
        $this->author = $author;
        $this->text   = $text;
        $this->initTimestamp();
    }

    // Вывод комментария
    public function render() {
        $a = htmlspecialchars($this->author);
        $t = nl2br(htmlspecialchars($this->text));
        return "<div class='comment'><b>$a</b> "
             . "<small>({$this->createdAt})</small><br>$t</div>";
    }
}

// Пост в блоге
class Post implements Renderable {
    use Timestampable;

    public $id;
    public $author;
    public $title;
    public $text;
    public $likes = 0;
    private $comments = [];

    public function __construct($id, $author, $title, $text) {
        $this->id     = $id;
        $this->author = $author;
        $this->title  = $title;
        $this->text   = $text;
        $this->initTimestamp();
    }

    public function addComment(Comment $c) {
        $this->comments[] = $c;
    }

    public function getComments() {
        return $this->comments;
    }

    public function commentsCount() {
        return count($this->comments);
    }

    // Добавить лайк
    public function like() {
        $this->likes++;
    }

    // Вывод поста
    public function render() {
        $t = htmlspecialchars($this->title);
        $a = htmlspecialchars($this->author);
        $x = nl2br(htmlspecialchars($this->text));
        $html  = "<div class='post'><h2>$t</h2>";
        $html .= "<small>$a &bull; {$this->createdAt} &bull; "
               . "комментариев: {$this->commentsCount()} &bull; "
               . "лайков: {$this->likes}</small>";
        $html .= "<p>$x</p></div>";
        return $html;
    }
}

// Коллекция постов + сохранение в JSON
class Blog {
    private $posts = [];
    private $file = "blog.json";

    // Новый пост — в начало списка
    public function addPost(Post $p) {
        array_unshift($this->posts, $p);
    }

    public function all() { return $this->posts; }

    // Следующий свободный id
    public function nextId() {
        $max = 0;
        foreach ($this->posts as $p) {
            if ($p->id > $max) $max = $p->id;
        }
        return $max + 1;
    }

    // Найти пост по id
    public function findPost($id) {
        foreach ($this->posts as $p) {
            if ($p->id === $id) return $p;
        }
        return null;
    }

    // Удалить пост
    public function removePost($id) {
        $this->posts = array_values(array_filter(
            $this->posts, fn($p) => $p->id !== $id
        ));
    }

    // Сохранить в JSON-файл
    public function save() {
        $data = [];
        foreach ($this->posts as $p) {
            $comments = [];
            foreach ($p->getComments() as $c) {
                $comments[] = [
                    "author"    => $c->author,
                    "text"      => $c->text,
                    "createdAt" => $c->createdAt,
                ];
            }
            $data[] = [
                "id"        => $p->id,
                "author"    => $p->author,
                "title"     => $p->title,
                "text"      => $p->text,
                "createdAt" => $p->createdAt,
                "likes"     => $p->likes,
                "comments"  => $comments,
            ];
        }
        file_put_contents($this->file,
            json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }

    // Загрузить из JSON-файла
    public function load() {
        if (!file_exists($this->file)) return;
        $data = json_decode(file_get_contents($this->file), true);
        foreach ($data ?? [] as $a) {
            $p = new Post($a["id"], $a["author"], $a["title"], $a["text"]);
            $p->createdAt = $a["createdAt"];
            $p->likes     = $a["likes"] ?? 0;
            foreach ($a["comments"] ?? [] as $ca) {
                $c = new Comment($ca["author"], $ca["text"]);
                $c->createdAt = $ca["createdAt"];
                $p->addComment($c);
            }
            $this->posts[] = $p;
        }
    }
}

// Загружаем блог
$blog = new Blog();
$blog->load();

// Определяем текущего пользователя (роль через адресную строку)
$userName = $_GET["name"] ?? "Автор";
$user = ($_GET["role"] ?? "") === "admin"
    ? new Admin($userName)
    : new User($userName);

// Обработка нового поста
if (isset($_POST["title"], $_POST["text"])) {
    $authorName = trim($_POST["author_name"] ?? "");
    if (trim($_POST["title"]) !== "" && trim($_POST["text"]) !== "") {
        $blog->addPost(new Post($blog->nextId(), $authorName,
                              trim($_POST["title"]), trim($_POST["text"])));
        $blog->save();
    }
    header("Location: index.php?role=" . ($_GET["role"] ?? "") . "&name=" . urlencode($authorName));
    exit;
}

// Обработка нового комментария
if (isset($_POST["comment_text"], $_POST["post_id"])) {
    $post = $blog->findPost((int)$_POST["post_id"]);
    $commentAuthor = trim($_POST["comment_author"] ?? "");
    if ($post && trim($_POST["comment_text"]) !== "") {
        $post->addComment(new Comment($commentAuthor, trim($_POST["comment_text"])));
        $blog->save();
    }
    header("Location: index.php?role=" . ($_GET["role"] ?? "") . "&name=" . urlencode($commentAuthor));
    exit;
}

// Обработка лайка
if (isset($_GET["like"])) {
    $post = $blog->findPost((int)$_GET["like"]);
    if ($post) {
        $post->like();
        $blog->save();
    }
    header("Location: index.php");
    exit;
}

// Удаление поста (только для админа)
if (isset($_GET["delete"]) && $user->canDelete()) {
    $blog->removePost((int)$_GET["delete"]);
    $blog->save();
    header("Location: index.php?role=admin");
    exit;
}
?>
<!DOCTYPE html>
<html lang="ru"><head>
  <meta charset="UTF-8"><title>Мини-блог</title>
  <style>
    body { font-family: sans-serif; max-width: 700px; margin: 30px auto; }
    .post { border: 1px solid #ddd; border-radius: 10px; padding: 12px 18px; margin: 14px 0; }
    .comment { background: #f6f0e7; border-radius: 8px; padding: 8px 12px; margin: 6px 0; }
    form { background: #fbeee0; padding: 12px; border-radius: 8px; margin: 10px 0; }
    textarea, input[type=text] { width: 95%; margin: 4px 0; }
    .actions a { margin-right: 10px; color: #047857; text-decoration: none; }
    .delete-link { color: #b91c1c; }
  </style>
</head><body>
  <h1>Мини-блог</h1>
  <p>Вы вошли как: <b><?= htmlspecialchars($user->name) ?></b> (<?= $user->getRole() ?>)
    | <a href="?role=admin&name=<?= urlencode($user->name) ?>">войти как админ</a>
    | <a href="./?name=<?= urlencode($user->name) ?>">войти как автор</a></p>

  <!-- Форма нового поста -->
  <form method="post">
    <b>Новый пост</b><br>
    <input type="text" name="author_name" placeholder="Ваше имя" value="<?= htmlspecialchars($user->name) ?>"><br>
    <input type="text" name="title" placeholder="Заголовок" required><br>
    <textarea name="text" rows="3" placeholder="Текст поста" required></textarea><br>
    <button>Опубликовать</button>
  </form>

  <!-- Вывод всех постов -->
  <?php foreach ($blog->all() as $post): ?>
    <?= $post->render() ?>

    <!-- Комментарии под постом -->
    <?php foreach ($post->getComments() as $c): ?>
      <?= $c->render() ?>
    <?php endforeach; ?>

    <!-- Кнопка лайка -->
    <div class="actions">
      <a href="?like=<?= $post->id ?>">Лайк (<?= $post->likes ?>)</a>
    </div>

    <!-- Форма комментария -->
    <form method="post">
      <input type="hidden" name="post_id" value="<?= $post->id ?>">
      <input type="text" name="comment_author" placeholder="Ваше имя" value="<?= htmlspecialchars($user->name) ?>"><br>
      <input type="text" name="comment_text" placeholder="Ваш комментарий..." required>
      <button>Отправить</button>
    </form>

    <!-- Кнопка удаления (только для админа) -->
    <?php if ($user->canDelete()): ?>
      <div class="actions">
        <a href="?role=admin&delete=<?= $post->id ?>" class="delete-link">Удалить пост</a>
      </div>
    <?php endif; ?>
  <?php endforeach; ?>
</body></html>
