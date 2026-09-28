# `bl-backpack` Dashboard Components Documentation
 
`DashboardOperation` provides a fluent, object-oriented API to construct structured, responsive dashboards with tabs, grid rows, columns, and dashbox widgets.

---

### Hierarchy & Architecture

```text
DashboardOperation
├── DashboardShortcut (header actions/links)
└── DashboardTab / DashboardMultiTab (navigation)
    └── DashboardRow (optional custom rows)
        └── DashboardColumn (grid: 1-12 width, offset)
            └── DashboardComponent / DashboardDashboxComponent
                └── DashboardBadge (status/notification badges)
```

---

### Component Reference

#### 1. `DashboardTab`
Top-level tab pane containing grid rows and columns.
- **Constructor:** `__construct(string $label, ?string $basename = null)`
- **Key Methods:**
    - `->col(DashboardColumn $col)`: Shorthand to append a column to the default row.
    - `->row(DashboardRow $row)`: Adds an explicit row.
    - `->component(DashboardComponent $comp)`: Appends a component.
    - `->badge(DashboardBadge $badge)`: Adds status/notification badges to the tab link.

#### 2. `DashboardMultiTab`
Renders a dropdown tab containing multiple sub-tabs.
- **Constructor:** `__construct(string $label, string $basename)`
- **Key Methods:**
    - `->tab(DashboardTab $tab)`: Adds child tabs.
    - `->badge(DashboardBadge $badge)`: Adds a badge to the parent dropdown.

#### 3. `DashboardRow`
Grid row container (Bootstrap `.row`).
- **Constructor:** `__construct(?string $class = null)`
- **Key Methods:**
    - `->col(DashboardColumn $col)`: Appends a column.
    - `->component(DashboardComponent $comp)`: Wraps component in a 12-width column.

#### 4. `DashboardColumn`
Grid column specifying width (1–12) and offset.
- **Constructor:** `__construct(int $width, int $offset = 0, ?string $class = null)`
- **Key Methods:**
    - `->component(?DashboardComponent $comp, ?int $index = null)`: Adds/inserts a component.
    - `->row(?DashboardRow $row)`: Supports nested grid rows.

#### 5. `DashboardComponent`
Renders a standalone Blade view (e.g., views containing custom card layouts or widgets).
- **Constructor:** `__construct(?string $basename, string $view, array $data = [])`

#### 6. `DashboardDashboxComponent` *(extends `DashboardComponent`)*
Standardized dashbox card rendering `bl-backpack.layout.dashbox` with collapsible body and optional footer.
- **Constructor:**
  ```php
  __construct(
      string $title,
      string $basename,
      string $body_view,
      ?string $footer_view = null,
      array $data = [],
      array $header_classes = [],
      array $body_classes = ["p-0"],
      array $footer_classes = []
  )
  ```
- **Key Methods:**
    - `->badge(DashboardBadge $badge)`: Adds a badge to the card header.

#### 7. `DashboardBadge`
Visual badge rendered on tabs, dashbox headers, or components.
- **Constructor:**
  ```php
  __construct(
      string $level,          // e.g., 'danger', 'warning', 'info', 'success'
      ?string $text = null,    // Badge count or label
      ?string $icon = null,    // e.g., 'warning', 'la-check'
      array $classes = [],     // Dynamic JS target classes (e.g., ['site-down-count'])
      ?string $tooltip = null, // Hover text
      bool $wide = false
  )
  ```

#### 8. `DashboardShortcut`
Header quick-action button or view rendered in the top-right navigation area.
- **Constructor:** `__construct(?string $basename, string $view, array $data = [])`

---

### Example Usage

```php
use Baseline\Backpack\Operations\DashboardComponents\{
    DashboardTab, DashboardColumn, DashboardDashboxComponent, 
    DashboardComponent, DashboardBadge, DashboardShortcut
};

public function setupDashboardOperation()
{
    $entry = $this->crud->getCurrentEntry();

    // 1. Header Shortcut
    $this->shortcut(new DashboardShortcut('quick_action', 'baseline.layout.shortcut.status'));

    // 2. Tab with Badge and Columns
    $this->tab(
        (new DashboardTab('Overview', 'overview'))
            ->badge(new DashboardBadge(level: 'danger', classes: ['site-down-count']))
            ->col(
                (new DashboardColumn(width: 6))
                    ->component(new DashboardComponent('overview_summary', 'baseline.client.dashboard.summary'))
            )
            ->col(
                (new DashboardColumn(width: 6))
                    ->component(new DashboardDashboxComponent(
                        title: 'Client FAQ',
                        basename: 'client_faq',
                        body_view: 'baseline.client.howto',
                        footer_view: 'baseline.client.howto_footer',
                        data: ['client' => $entry]
                    ))
            )
    );
}
```
