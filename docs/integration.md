# Connect an exam office system

Two hooks. Both give the quiz as `\local_quizmakeup\local\access` with the public properties `course`, `cm` and `quiz`.

## `\local_quizmakeup\hook\request_changed`

Sent after a change is saved. Properties: `caseid`, `userid` (the student) and `action`: `sent`, `checked`, `granted`, `moved`, `declined`, `withdrawn`, `undone`, `absent` or `came`. There is no reason in it.

## `\local_quizmakeup\hook\collect_sittings`

Sent before a date is suggested. Call `add_sitting(int $timeopen, int $timeclose, int $places = 0, string $room = '')`. The same times and room are not added twice. It runs while somebody waits for a page, so answer from your own table and not from another server.

```php
// db/hooks.php of your plugin
$callbacks = [
    [
        'hook' => \local_quizmakeup\hook\request_changed::class,
        'callback' => [\local_yourplugin\hook_callbacks::class, 'makeup_changed'],
    ],
];
```

```php
public static function makeup_changed(\local_quizmakeup\hook\request_changed $hook): void {
    if ($hook->action === 'granted') {
        your_queue::add($hook->access->quiz->id, $hook->userid);
    }
}
```

Each step also sends an event (`\local_quizmakeup\event\...`) for the log of Moodle.
