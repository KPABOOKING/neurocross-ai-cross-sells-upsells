<div align="center">

# 🧠 NeuroCross AI — Cross-Sells & Upsells for WooCommerce

**Local AI (WebGPU) + Smart Server-Side Product Matching Engine**

[![WordPress](https://img.shields.io/badge/WordPress-6.0%2B-21759B?logo=wordpress&logoColor=white)](https://wordpress.org)
[![WooCommerce](https://img.shields.io/badge/WooCommerce-7.0%2B-96588A?logo=woocommerce&logoColor=white)](https://woocommerce.com)
[![PHP](https://img.shields.io/badge/PHP-7.4%2B-777BB4?logo=php&logoColor=white)](https://php.net)
[![Version](https://img.shields.io/badge/version-2.0.0-9333EA)](https://neurocross.ru)
[![License](https://img.shields.io/badge/license-GPL--2.0%2B-blue)](LICENSE)

[🇷🇺 Русская версия](#-русская-версия) • [🇬🇧 English version](#-english-version)

</div>

---

## 🇬🇧 English Version

### What is NeuroCross AI?

**NeuroCross AI** is a WooCommerce plugin that automatically generates **Cross-Sells** and **Upsells** using a **5-step AI Pilot Wizard** powered by local browser AI (WebGPU) or a smart server-side matching engine. It analyzes your product catalog, category relationships, and attribute data to build highly relevant product bundles — without sending any data to external AI providers.

### ✨ Key Features

- **🧠 5-Step AI Pilot Wizard**
  1. Choose recommendation type (Cross-Sells / Upsells / Both)
  2. Hardware diagnostics — run AI locally via **WebGPU** or fall back to the dynamic server engine
  3. Auto-generate a **category relationship matrix** (which sections link to which)
  4. **Data-Driven attribute analysis** — classify attributes as size / brand / style by real DB values
  5. Run background catalog synchronization (close the tab — the server keeps working)

- **⚡ Local WebGPU AI (no cloud API keys, no data leaks)**
  - Bundled models: **SmolLM2 360M**, **Llama 3.2 1B**, **Qwen 2.5 1.5B**, **Gemma 2 2B**
  - Auto-detects your GPU (integrated vs discrete) and filters models by available VRAM
  - Graceful fallback to the server engine if WebGPU is unavailable

- **🔗 Smart Matching Engine**
  - SKU / article matching with weighted scoring
  - Size, brand, style and conflict-penalty weights
  - Configurable compatibility threshold (soft → ultra-strict)
  - "Orphan" mode: skip unmatched products or fill from popular items in target category

- **🎨 Frontend Display**
  - Beautiful **Swiper slider** or **grid** layout
  - Auto-detects your active theme and hooks into the correct position
  - Manual shortcode or PHP snippet available
  - Fully customizable arrow style (color, size, padding, radius)

- **⏪ Rollback & Cleanup**
  - Every modified product is backed up (`_nc_backup_upsells`, `_nc_backup_crosssells`)
  - One-click rollback or full wipe of all links

- **📊 Logging & Support**
  - Built-in system log viewer
  - In-dashboard support ticket system with screenshot upload

### 🆚 Free vs PRO

| Feature | Free | PRO |
|---|---|---|
| Products processed | Up to **500** | ♾️ Unlimited |
| Target categories per section | 2 | Up to **10** |
| Attributes analyzed | Top 5 | All |
| Local WebGPU models | 4 (up to 2B) | **12+** (Llama 3.1 8B, Qwen 2.5 14B, DeepSeek-R1 7B) |
| CRON auto-sync | ❌ | ✅ |
| Auto-match on product import | ❌ | ✅ |
| Background batch linking | ✅ | ✅ |

👉 **[Upgrade to PRO](https://neurocross.ru/#pricing)**

### 📦 Installation

1. Download the plugin ZIP or clone this repo into `wp-content/plugins/neurocross-ai/`
2. Activate **WooCommerce** (required)
3. Activate **NeuroCross AI** from *Plugins → Installed Plugins*
4. Go to **WooCommerce → ⚡ NeuroCross AI** and follow the 5-step wizard

### 🚀 Quick Start

1. **Step 1** — Pick recommendation type (Cross-Sells / Upsells / Both)
2. **Step 2** — Run hardware diagnostics. Use WebGPU if your browser supports it, otherwise pick **Dynamic Server** mode
3. **Step 3** — Click **"Generate category map"** and fine-tune links manually if needed
4. **Step 4** — Analyze attribute structure and assign roles (size / brand / style)
5. **Step 5** — Set matching strictness and launch background sync

The server builds bundles in the background — you can safely close the tab.

### 🖥 Requirements

- WordPress **6.0+**
- WooCommerce **7.0+**
- PHP **7.4+**
- A browser with **WebGPU** support (Chrome 113+, Edge 113+) for local AI *(optional — server mode works everywhere)*

### 🔒 Privacy

NeuroCross AI **never sends your product catalog to third-party AI services**. In WebGPU mode, the model runs **entirely in your browser**. In server mode, all matching is done locally on your own server.

### 📚 Documentation

- [CRON setup guide](https://neurocross.ru/docs/#doc-sync-cron)
- [Full documentation](https://neurocross.ru/docs/)
- [Support portal](https://neurocross.ru/cabinet/)

### 📄 License

GPL-2.0-or-later — see [LICENSE](LICENSE).

### 👤 Author

**Artem Fedorov (NeuroLocal)** — [neurocross.ru](https://neurocross.ru)

---

## 🇷🇺 Русская версия

### Что такое NeuroCross AI?

**NeuroCross AI** — это плагин для WooCommerce, который автоматически генерирует **Кросс-сейлы** (Cross-Sells) и **Апсейлы** (Upsells) с помощью **5-шагового Мастера ИИ-Пилота**. Работает на локальном ИИ в браузере (WebGPU) или на умном серверном движке сопоставления. Плагин анализирует каталог товаров, связи категорий и значения характеристик, чтобы строить максимально релевантные комплекты — **без передачи данных во внешние AI-сервисы**.

### ✨ Ключевые возможности

- **🧠 5-шаговый Мастер ИИ-Пилота**
  1. Выбор типа рекомендаций (Кросс-сейлы / Апсейлы / Оба блока)
  2. Аппаратная диагностика — запуск ИИ локально через **WebGPU** или откат на серверный движок
  3. Автогенерация **матрицы связей категорий** (какой раздел с каким связывать)
  4. **Data-Driven анализ характеристик** — классификация атрибутов как размер / бренд / стиль по реальным значениям в БД
  5. Фоновая синхронизация каталога (вкладку можно закрыть — сервер продолжит работу)

- **⚡ Локальный WebGPU ИИ (без облачных API-ключей и утечек данных)**
  - Встроенные модели: **SmolLM2 360M**, **Llama 3.2 1B**, **Qwen 2.5 1.5B**, **Gemma 2 2B**
  - Автоопределение видеокарты (встроенная / дискретная) и фильтрация моделей по доступной VRAM
  - Аккуратный откат на серверный движок при отсутствии WebGPU

- **🔗 Умный движок сопоставления**
  - Сопоставление по артикулам с весовыми коэффициентами
  - Веса размера, бренда, стиля и штраф за конфликт
  - Настраиваемый порог совместимости (мягкий → ультра-строгий)
  - Режим «сирот»: пропустить товар или дополнить популярными из целевой категории

- **🎨 Вывод на сайте**
  - Красивый **Swiper-слайдер** или **сетка**
  - Автоопределение активной темы и подстановка в правильный хук
  - Ручной шорткод или PHP-сниппет
  - Полная настройка стрелок слайдера (цвет, размер, отступы, скругление)

- **⏪ Откат и очистка**
  - Для каждого изменённого товара создаётся резервная копия (`_nc_backup_upsells`, `_nc_backup_crosssells`)
  - Откат в один клик или полная очистка всех связей

- **📊 Логи и поддержка**
  - Встроенный просмотрщик системного лога
  - Тикет-система поддержки прямо из админки с загрузкой скриншотов

### 🆚 Бесплатная версия vs PRO

| Возможность | Free | PRO |
|---|---|---|
| Обрабатываемых товаров | До **500** | ♾️ Без лимита |
| Целевых категорий на раздел | 2 | До **10** |
| Анализируемых атрибутов | Топ-5 | Все |
| Локальных WebGPU моделей | 4 (до 2B) | **12+** (Llama 3.1 8B, Qwen 2.5 14B, DeepSeek-R1 7B) |
| CRON-автосинхронизация | ❌ | ✅ |
| Автоподбор при импорте товаров | ❌ | ✅ |
| Фоновая пакетная перелинковка | ✅ | ✅ |

👉 **[Перейти на PRO](https://neurocross.ru/#pricing)**

### 📦 Установка

1. Скачайте ZIP-архив плагина или склонируйте репозиторий в `wp-content/plugins/neurocross-ai/`
2. Активируйте **WooCommerce** (обязательное требование)
3. Активируйте **NeuroCross AI** в разделе *Плагины → Установленные плагины*
4. Перейдите в **WooCommerce → ⚡ NeuroCross AI** и пройдите 5 шагов мастера

### 🚀 Быстрый старт

1. **Шаг 1** — Выберите тип рекомендаций (Кросс-сейлы / Апсейлы / Оба)
2. **Шаг 2** — Запустите диагностику видеокарты. Если браузер поддерживает WebGPU — используйте его, иначе выберите **Динамический Серверный** режим
3. **Шаг 3** — Нажмите **«Сформировать карту связей разделов»** и при необходимости отредактируйте связи вручную
4. **Шаг 4** — Проанализируйте структуру характеристик и назначьте роли (размер / бренд / стиль)
5. **Шаг 5** — Задайте строгость подбора и запустите фоновую синхронизацию

Сервер собирает комплекты в фоне — вкладку можно закрыть.

### 🖥 Требования

- WordPress **6.0+**
- WooCommerce **7.0+**
- PHP **7.4+**
- Браузер с поддержкой **WebGPU** (Chrome 113+, Edge 113+, Firefox, Yandex) для локального ИИ *(опционально — серверный режим работает везде)*

### 🔒 Приватность

NeuroCross AI **никогда не отправляет ваш каталог товаров во внешние AI-сервисы**. В режиме WebGPU модель работает **полностью в вашем браузере**. В серверном режиме всё сопоставление выполняется локально на вашем собственном сервере.

### 📚 Документация

- [Инструкция по настройке CRON](https://neurocross.ru/docs/#doc-sync-cron)
- [Полная документация](https://neurocross.ru/docs/)
- [Портал поддержки](https://neurocross.ru/cabinet/)

### 📄 Лицензия

GPL-2.0-or-later — см. [LICENSE](LICENSE).

### 👤 Автор

**Артём Фёдоров (NeuroLocal)** — [neurocross.ru](https://neurocross.ru)