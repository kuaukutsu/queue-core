## Интерфейсы для обработки задач через внешнюю очередь

[![PHP Version Require](http://poser.pugx.org/kuaukutsu/queue-core/require/php)](https://packagist.org/packages/kuaukutsu/queue-core)
[![License](http://poser.pugx.org/kuaukutsu/queue-core/license)](https://packagist.org/packages/kuaukutsu/queue-core)
[![Psalm Level](https://shepherd.dev/github/kuaukutsu/queue-core/level.svg)](https://shepherd.dev/github/kuaukutsu/queue-core)
[![Psalm Type Coverage](https://shepherd.dev/github/kuaukutsu/queue-core/coverage.svg)](https://shepherd.dev/github/kuaukutsu/queue-core)

### RabbitMQ

```shell
composer require kuaukutsu/poc-queue-amqp
```

### Redis

```shell
composer require kuaukutsu/poc-queue-redis
```

### Формат сообщений

`QueueMessage::makeMessage($task, $context)` записывает пару `QueueTask` и `QueueContext`
в формате `serialize()` PHP. `QueueMessage::makeFromMessage($body)` читает сообщения в этом
формате. Если аргументы задачи или атрибуты контекста содержат DTO или перечисления,
укажите их классы в `allowedClasses`, в том числе для вложенных значений. Классы должны
быть доступны через автозагрузку.

```php
use App\Queue\Person;
use kuaukutsu\queue\core\QueueMessage;

$message = QueueMessage::makeFromMessage($body, allowedClasses: [Person::class]);
```

Поля проверяются при создании `QueueTask` и `QueueContext`, а также при изменении контекста.
Пустые `target` и `routingKey`, целочисленные и пустые ключи верхнего уровня в `arguments` и
`external`, а также отрицательные `timeout` и `attempt` приводят к `InvalidArgumentException`.
Нулевые `timeout` и `attempt` допустимы. Вложенные списки и DTO можно передавать как значения.
Класс `target` разрешается при исполнении задачи.

Некорректные сообщения и недоступные или неразрешённые классы приводят к `InvalidArgumentException`.
Передавайте в `makeFromMessage()` только данные от доверенных производителей. PHP-десериализация
небезопасна для недоверенных данных даже со списком разрешённых классов.
