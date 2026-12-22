# Payment Bundle

支付模块组件：支付与退款实体、网关注册表、统一的下单/退款/异步通知流程，以及一组可选的 REST 接口与 Messenger 超时取消。

### 安装

```bash
$ composer require siganushka/payment-bundle
```

网关按需安装，未安装依赖的网关会在容器编译期自动移除，不影响其它网关使用：

```bash
$ composer require siganushka/api-factory-bundle siganushka/alipay-api
$ composer require siganushka/api-factory-bundle siganushka/wxpay-api
```

### 配置

```yaml
# ./config/packages/siganushka_payment.yaml

siganushka_payment:
    payment_class: App\Entity\Payment
    payment_refund_class: App\Entity\PaymentRefund

    # 可选配置（默认值见括号）
    # payment_number_generator: Siganushka\PaymentBundle\Generator\PaymentNumberGenerator
    # payment_cancel_transport: null（配置后由 Messenger 异步处理超时取消）
    # payment_cancel_seconds: 3600
```

`payment_class`、`payment_refund_class` 为必填，分别对应 `Entity\AbstractPayment` 与 `Entity\AbstractPaymentRefund`。

支付与退款实体通过接口映射，需要为其指定**具体的 Doctrine 实体**：

```yaml
# ./config/packages/doctrine.yaml

doctrine:
    orm:
        resolve_target_entities:
            Siganushka\PaymentBundle\Model\PaymentInterface: App\Entity\Payment
            Siganushka\PaymentBundle\Model\PaymentRefundInterface: App\Entity\PaymentRefund
```

### 实体

组件只提供映射超类，需要在项目中继承：

```php
// ./src/Entity/Payment.php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Siganushka\PaymentBundle\Entity\AbstractPayment;

#[ORM\Entity]
class Payment extends AbstractPayment
{
}
```

金额统一以**最小货币单位（分）**存储与传输，`currency` 由组件记录、由项目在实体构造函数中赋值：

```php
public function __construct(string $gateway, Order $order)
{
    $this->amount = $order->getTotal();
    $this->currency = 'CNY';

    parent::__construct($gateway);
}
```

更新数据库结构：

```bash
$ php bin/console doctrine:schema:update --force
```

### 网关

内置网关通过 `AsTaggedItem` 注册到 `PaymentGatewayRegistry`，支付实体的 `gateway` 即网关名：

| 网关名         | 返回结构                                |
| -------------- | --------------------------------------- |
| `alipay_app`   | `['params' => string]`（App 支付串）     |
| `alipay_page`  | `['url' => string]`（网页支付链接）      |
| `wxpay_app`    | 微信 App 支付参数数组                    |
| `wxpay_jsapi`  | 微信 JSAPI 支付参数数组                  |
| `wxpay_native` | `['code_url' => string]`（扫码链接）     |

新增网关实现 `Gateway\PaymentGatewayInterface` 并标记 `#[AsTaggedItem('网关名')]` 即可自动注册；`AbstractPaymentGateway` 已提供通知地址生成，`AbstractAlipay`、`AbstractWxpay` 提供退款与通知解析的公共实现。

`wxpay_jsapi` 需要在支付实体的 `context()` 中返回 `openid`，否则抛出 `PaymentContextRequiredException`。

### 接口

| 方法   | 路径                          | 说明                        |
| ------ | ----------------------------- | --------------------------- |
| GET    | `/payments`                   | 分页查询（支持 `number`、`gateway`、`state`、`createdAt`、`dtype`） |
| POST   | `/payments`                   | 创建支付并调用网关下单      |
| GET    | `/payments/{number}`          | 支付详情                    |
| POST   | `/payments/{number}/refunds`  | 发起退款                    |
| POST   | `/payments/{gateway}/notify`  | 渠道异步通知（请求方法由渠道决定） |

路由需在项目中引入，通知路由必须对渠道开放（不能加鉴权）：

```yaml
# ./config/routes.yaml

siganushka_payment:
    resource: "@SiganushkaPaymentBundle/config/routes.php"
    prefix: /rest
    stateless: true

siganushka_payment_notify:
    resource: "@SiganushkaPaymentBundle/config/routes_notify.php"
    prefix: /rest
```

### 通知处理

- 通知默认验签，仅在 `kernel.debug` 为 `true` 时跳过，生产环境不要开启 debug。
- 通知金额与支付/退款金额不一致、网关与支付不匹配、签名非法时，按渠道要求返回失败响应并记录日志。
- 支付状态单向流转：`succeed` 为终态，重复通知幂等；已取消的支付收到成功通知时会记录 warning 并以成功状态为准。
- 退款以渠道异步通知为准：受理成功不等于退款成功，未收到通知的退款单视为处理中并占用可退额度，收到失败通知后记录失败原因并释放额度。
- 同一渠道订单号的通知在事务内对支付/退款行加悲观写锁，避免重复通知并发写入。

### 测试

```bash
$ composer tools:run
```
