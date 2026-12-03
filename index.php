<?php
class Task {
    public $id;
    public $title;
    public $done = false;
    public $priority = "normal";

    public function __construct($id, $title, $priority = "normal") {
        $this->id = $id;
        $this->title = $title;
        $this->priority = $priority;
    }

    public function toggle() {
        $this->done = !$this->done;
    }

    public function toArray() {
        return [
            "id"       => $this->id,
            "title"    => $this->title,
            "done"     => $this->done,
            "priority" => $this->priority,
        ];
    }

    public static function fromArray($a) {
        $task = new Task($a["id"], $a["title"], $a["priority"] ?? "normal");
        $task->done = $a["done"];
        return $task;
    }
}

class TaskList {
    private $tasks = [];
    private $file = "tasks.json";

    public function add(Task $t) {
        $this->tasks[] = $t;
    }

    public function all() {
        return $this->tasks;
    }

    public function nextId() {
        $max = 0;
        foreach ($this->tasks as $t) {
            if ($t->id > $max) $max = $t->id;
        }
        return $max + 1;
    }

    public function find($id) {
        foreach ($this->tasks as $t) {
            if ($t->id === $id) return $t;
        }
        return null;
    }

    public function remove($id) {
        $this->tasks = array_values(array_filter(
            $this->tasks,
            fn($t) => $t->id !== $id
        ));
    }

    public function save() {
        $data = [];
        foreach ($this->tasks as $t) {
            $data[] = $t->toArray();
        }
        file_put_contents(
            $this->file,
            json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
        );
    }

    public function load() {
        if (!file_exists($this->file)) return;
        $data = json_decode(file_get_contents($this->file), true);
        foreach ($data ?? [] as $a) {
            $this->tasks[] = Task::fromArray($a);
        }
    }

    public function countDone() {
        $count = 0;
        foreach ($this->tasks as $t) {
            if ($t->done) $count++;
        }
        return $count;
    }

    public function filter($mode) {
        if ($mode === "active") {
            return array_values(array_filter($this->tasks, fn($t) => !$t->done));
        }
        if ($mode === "done") {
            return array_values(array_filter($this->tasks, fn($t) => $t->done));
        }
        return $this->tasks;
    }
}

$list = new TaskList();
$list->load();

$filter = $_GET["filter"] ?? "all";

if (isset($_POST["title"]) && trim($_POST["title"]) !== "") {
    $priority = $_POST["priority"] ?? "normal";
    $list->add(new Task($list->nextId(), trim($_POST["title"]), $priority));
    $list->save();
    header("Location: index.php?filter=" . $filter);
    exit;
}

if (isset($_GET["toggle"])) {
    $task = $list->find((int)$_GET["toggle"]);
    if ($task) {
        $task->toggle();
        $list->save();
    }
    header("Location: index.php?filter=" . $filter);
    exit;
}

if (isset($_GET["delete"])) {
    $list->remove((int)$_GET["delete"]);
    $list->save();
    header("Location: index.php?filter=" . $filter);
    exit;
}

$tasks = $list->filter($filter);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
  <meta charset="UTF-8">
  <title>Мой список задач</title>
  <style>
    body { font-family: sans-serif; max-width: 600px; margin: 30px auto; }
    .done { text-decoration: line-through; color: gray; }
    li { margin: 6px 0; }
    a { color: #047857; text-decoration: none; margin-left: 8px; }
    .stats { color: #555; margin-bottom: 15px; }
    .filters a { margin-right: 10px; }
    .filters a.active { font-weight: bold; }
    .important { color: #b91c1c; font-weight: bold; }
  </style>
</head>
<body>
  <h1>Мой список задач</h1>

  <p class="stats">
    Всего задач: <?= count($list->all()) ?>,
    выполнено: <?= $list->countDone() ?>,
    осталось: <?= count($list->all()) - $list->countDone() ?>
  </p>

  <p class="filters">
    <a href="?filter=all" class="<?= $filter === 'all' ? 'active' : '' ?>">Все</a>
    <a href="?filter=active" class="<?= $filter === 'active' ? 'active' : '' ?>">Активные</a>
    <a href="?filter=done" class="<?= $filter === 'done' ? 'active' : '' ?>">Выполненные</a>
  </p>

  <form method="post">
    <input type="text" name="title" placeholder="Новая задача..." required>
    <select name="priority">
      <option value="normal">Обычная</option>
      <option value="important">Важная</option>
    </select>
    <button type="submit">Добавить</button>
  </form>

  <ul>
  <?php foreach ($tasks as $t): ?>
    <li class="<?= $t->done ? "done" : "" ?>">
      <?php if ($t->priority === "important"): ?>
        <span class="important">[Важно]</span>
      <?php endif; ?>
      <?= htmlspecialchars($t->title) ?>
      <a href="?toggle=<?= $t->id ?>&filter=<?= $filter ?>">Готово</a>
      <a href="?delete=<?= $t->id ?>&filter=<?= $filter ?>">Удалить</a>
    </li>
  <?php endforeach; ?>
  </ul>

  <?php if (count($tasks) === 0): ?>
    <p>Пока задач нет. Добавьте первую!</p>
  <?php endif; ?>

</body>
</html>