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

### Формат сообщений и совместимость

`QueueMessage::makeMessage($task, $context)` записывает пару `QueueTask` и `QueueContext`
в прежнем формате `serialize()` PHP на всех хостах. `QueueMessage::makeFromMessage($body)`
читает этот формат независимо от наличия `igbinary`. Для скаляров и массивов достаточно
обычного вызова. Если в аргументах задачи или атрибутах контекста есть DTO, перечислите их
классы явно, включая вложенные классы. Классы должны быть доступны через автозагрузку.

```php
use App\Queue\Person;
use kuaukutsu\queue\core\QueueMessage;

$message = QueueMessage::makeFromMessage($body, allowedClasses: [Person::class]);
```

Некорректные сообщения и недоступные или неразрешённые классы приводят к `InvalidArgumentException`.
Передавайте в `makeFromMessage()` только данные от доверенных производителей. Список
`allowedClasses` управляет восстановлением DTO из PHP-формата. PHP-десериализация
небезопасна для недоверенных данных даже со списком разрешённых классов.

Для миграции сначала обновите потребителей. Старые потребители с включённым `igbinary`
ожидают бинарный формат и не смогут читать новые сообщения PHP. Чтобы обработать остаток
бинарных сообщений, включите режим миграции для доверенной очереди на потребителях
с совместимым расширением `igbinary`.

```php
$message = QueueMessage::makeFromMessage(
    $body,
    allowedClasses: [Person::class],
    allowLegacyIgbinary: true,
);
```

В режиме миграции `allowedClasses` по-прежнему применяется к PHP-формату. При чтении
старого бинарного формата используются классы, доступные приложению. Как только все
потребители готовы, обновите производителей. После обработки остатка бинарных сообщений
отключите `allowLegacyIgbinary`. Если расширение недоступно, потребитель сможет читать
PHP-сообщения. Для обработки старых бинарных сообщений потребуется потребитель
с расширением, иначе декодирование завершится `InvalidArgumentException`.
