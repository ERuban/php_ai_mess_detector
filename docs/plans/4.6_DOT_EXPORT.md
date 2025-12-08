# Dependency Graph Export (DOT/Graphviz)

**Этап:** 4 (Интеграции и DX)
**ID:** 4.6
**Сложность:** Низкая
**Зависимости:** DependencyGraph (уже реализован)

---

## Обзор

Экспорт графа зависимостей в формат DOT для визуализации с помощью Graphviz.

### Use Cases

1. **Документация** — визуализация архитектуры
2. **Code review** — понимание зависимостей модуля
3. **Refactoring** — идентификация tightly coupled компонентов
4. **Onboarding** — знакомство с проектом

---

## DOT Format

```dot
digraph Dependencies {
    rankdir=LR;
    node [shape=box, style=filled, fillcolor=lightblue];

    // Nodes
    "App\\Service\\UserService" [label="UserService"];
    "App\\Repository\\UserRepository" [label="UserRepository"];
    "App\\Entity\\User" [label="User"];

    // Edges
    "App\\Service\\UserService" -> "App\\Repository\\UserRepository";
    "App\\Service\\UserService" -> "App\\Entity\\User";
    "App\\Repository\\UserRepository" -> "App\\Entity\\User";
}
```

### Rendered Output

```
┌─────────────┐     ┌────────────────┐     ┌──────┐
│ UserService │ --> │ UserRepository │ --> │ User │
└─────────────┘     └────────────────┘     └──────┘
       │                                      ▲
       └──────────────────────────────────────┘
```

---

## Архитектура

### Файловая структура

```
src/Analysis/DependencyGraph/
├── DependencyGraph.php           # существующий
├── DependencyGraphBuilder.php    # существующий
└── Export/
    ├── GraphExporter.php         # Interface
    ├── DotExporter.php           # DOT format
    └── MermaidExporter.php       # Mermaid format (optional)
```

---

## GraphExporter Interface

```php
interface GraphExporter
{
    public function export(DependencyGraph $graph): string;

    public function getFormat(): string;

    public function getFileExtension(): string;
}
```

---

## DotExporter

```php
final class DotExporter implements GraphExporter
{
    public function __construct(
        private readonly DotExporterOptions $options = new DotExporterOptions(),
    ) {}

    public function export(DependencyGraph $graph): string
    {
        $lines = [];
        $lines[] = 'digraph Dependencies {';
        $lines[] = '    rankdir=' . $this->options->direction . ';';
        $lines[] = '    node [shape=box, style=filled, fillcolor=lightblue, fontname="Arial"];';
        $lines[] = '    edge [color=gray];';
        $lines[] = '';

        // Group by namespace if enabled
        if ($this->options->groupByNamespace) {
            $lines = [...$lines, ...$this->exportWithClusters($graph)];
        } else {
            $lines = [...$lines, ...$this->exportFlat($graph)];
        }

        $lines[] = '}';

        return implode("\n", $lines);
    }

    private function exportFlat(DependencyGraph $graph): array
    {
        $lines = [];

        // Nodes
        $lines[] = '    // Nodes';
        foreach ($graph->getNodes() as $node) {
            $label = $this->getLabel($node);
            $color = $this->getNodeColor($node, $graph);
            $lines[] = sprintf(
                '    "%s" [label="%s", fillcolor="%s"];',
                $this->escape($node),
                $this->escape($label),
                $color
            );
        }

        $lines[] = '';

        // Edges
        $lines[] = '    // Edges';
        foreach ($graph->getEdges() as $edge) {
            $lines[] = sprintf(
                '    "%s" -> "%s";',
                $this->escape($edge['from']),
                $this->escape($edge['to'])
            );
        }

        return $lines;
    }

    private function exportWithClusters(DependencyGraph $graph): array
    {
        $lines = [];
        $byNamespace = $this->groupByNamespace($graph->getNodes());

        // Subgraphs for each namespace
        $clusterIndex = 0;
        foreach ($byNamespace as $namespace => $nodes) {
            $lines[] = sprintf('    subgraph cluster_%d {', $clusterIndex++);
            $lines[] = sprintf('        label="%s";', $this->escape($namespace ?: 'Global'));
            $lines[] = '        style=filled;';
            $lines[] = '        fillcolor=lightyellow;';
            $lines[] = '';

            foreach ($nodes as $node) {
                $label = $this->getShortLabel($node);
                $color = $this->getNodeColor($node, $graph);
                $lines[] = sprintf(
                    '        "%s" [label="%s", fillcolor="%s"];',
                    $this->escape($node),
                    $this->escape($label),
                    $color
                );
            }

            $lines[] = '    }';
            $lines[] = '';
        }

        // Edges (outside clusters)
        $lines[] = '    // Edges';
        foreach ($graph->getEdges() as $edge) {
            $lines[] = sprintf(
                '    "%s" -> "%s";',
                $this->escape($edge['from']),
                $this->escape($edge['to'])
            );
        }

        return $lines;
    }

    private function getLabel(string $fqcn): string
    {
        if ($this->options->shortLabels) {
            return $this->getShortLabel($fqcn);
        }
        return $fqcn;
    }

    private function getShortLabel(string $fqcn): string
    {
        $parts = explode('\\', $fqcn);
        return end($parts);
    }

    private function getNodeColor(string $node, DependencyGraph $graph): string
    {
        // Color by instability
        $metrics = $graph->getNodeMetrics($node);
        if ($metrics === null) {
            return 'lightblue';
        }

        $instability = $metrics['instability'] ?? 0.5;

        // Green (stable) -> Yellow -> Red (unstable)
        if ($instability < 0.3) {
            return 'lightgreen';
        }
        if ($instability < 0.7) {
            return 'lightyellow';
        }
        return 'lightcoral';
    }

    private function groupByNamespace(array $nodes): array
    {
        $grouped = [];
        foreach ($nodes as $node) {
            $namespace = $this->extractNamespace($node);
            $grouped[$namespace][] = $node;
        }
        ksort($grouped);
        return $grouped;
    }

    private function extractNamespace(string $fqcn): string
    {
        $pos = strrpos($fqcn, '\\');
        return $pos !== false ? substr($fqcn, 0, $pos) : '';
    }

    private function escape(string $value): string
    {
        return str_replace(['"', '\\'], ['\\"', '\\\\'], $value);
    }

    public function getFormat(): string
    {
        return 'dot';
    }

    public function getFileExtension(): string
    {
        return 'dot';
    }
}

final readonly class DotExporterOptions
{
    public function __construct(
        public string $direction = 'LR',           // LR, TB, RL, BT
        public bool $groupByNamespace = true,
        public bool $shortLabels = true,
        public bool $colorByInstability = true,
        public ?array $includeNamespaces = null,   // null = all
        public array $excludeNamespaces = [],
    ) {}
}
```

---

## CLI Command

### Dedicated Command

```php
#[AsCommand(
    name: 'graph:export',
    description: 'Export dependency graph'
)]
final class GraphExportCommand extends Command
{
    protected function configure(): void
    {
        $this
            ->addArgument(
                'paths',
                InputArgument::IS_ARRAY | InputArgument::REQUIRED,
                'Paths to analyze'
            )
            ->addOption(
                'output',
                'o',
                InputOption::VALUE_REQUIRED,
                'Output file (default: stdout)'
            )
            ->addOption(
                'format',
                'f',
                InputOption::VALUE_REQUIRED,
                'Output format (dot, mermaid)',
                'dot'
            )
            ->addOption(
                'direction',
                'd',
                InputOption::VALUE_REQUIRED,
                'Graph direction (LR, TB, RL, BT)',
                'LR'
            )
            ->addOption(
                'no-clusters',
                null,
                InputOption::VALUE_NONE,
                'Do not group by namespace'
            )
            ->addOption(
                'namespace',
                null,
                InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY,
                'Include only these namespaces'
            )
            ->addOption(
                'exclude-namespace',
                null,
                InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY,
                'Exclude these namespaces'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $paths = $input->getArgument('paths');

        // Build dependency graph
        $graph = $this->buildGraph($paths);

        // Create exporter with options
        $options = new DotExporterOptions(
            direction: $input->getOption('direction'),
            groupByNamespace: !$input->getOption('no-clusters'),
            includeNamespaces: $input->getOption('namespace') ?: null,
            excludeNamespaces: $input->getOption('exclude-namespace'),
        );

        $exporter = $this->getExporter($input->getOption('format'), $options);
        $content = $exporter->export($graph);

        // Output
        if ($outputFile = $input->getOption('output')) {
            file_put_contents($outputFile, $content);
            $output->writeln("<info>Graph exported to $outputFile</info>");
        } else {
            $output->write($content);
        }

        return Command::SUCCESS;
    }
}
```

### Usage

```bash
# Export to stdout
bin/aimd graph:export src/

# Export to file
bin/aimd graph:export src/ -o graph.dot

# Render with Graphviz
bin/aimd graph:export src/ -o graph.dot && dot -Tpng graph.dot -o graph.png

# Filter by namespace
bin/aimd graph:export src/ --namespace=App\\Service --namespace=App\\Repository

# Exclude tests
bin/aimd graph:export src/ --exclude-namespace=App\\Tests

# Different layout
bin/aimd graph:export src/ -d TB  # Top to bottom
```

---

## MermaidExporter (Optional)

```php
final class MermaidExporter implements GraphExporter
{
    public function export(DependencyGraph $graph): string
    {
        $lines = ['graph LR'];

        foreach ($graph->getEdges() as $edge) {
            $from = $this->sanitize($edge['from']);
            $to = $this->sanitize($edge['to']);
            $lines[] = "    $from --> $to";
        }

        return implode("\n", $lines);
    }

    private function sanitize(string $name): string
    {
        // Mermaid doesn't like backslashes
        return str_replace('\\', '_', $name);
    }

    public function getFormat(): string
    {
        return 'mermaid';
    }

    public function getFileExtension(): string
    {
        return 'mmd';
    }
}
```

### Mermaid Output

```mermaid
graph LR
    App_Service_UserService --> App_Repository_UserRepository
    App_Service_UserService --> App_Entity_User
    App_Repository_UserRepository --> App_Entity_User
```

---

## Highlighting Features

### Highlight Cycles

```php
// В DotExporter
private function highlightCycles(DependencyGraph $graph, array $cycles): array
{
    $lines = [];

    foreach ($cycles as $i => $cycle) {
        $color = $this->getCycleColor($i);

        foreach ($cycle->path as $j => $node) {
            if ($j < count($cycle->path) - 1) {
                $next = $cycle->path[$j + 1];
                $lines[] = sprintf(
                    '    "%s" -> "%s" [color="%s", penwidth=2];',
                    $this->escape($node),
                    $this->escape($next),
                    $color
                );
            }
        }
    }

    return $lines;
}
```

### Highlight High Coupling

```php
// Nodes with high efferent coupling in red
private function getNodeColor(string $node, DependencyGraph $graph): string
{
    $ce = count($graph->getDependencies($node));

    if ($ce > 10) {
        return 'red';
    }
    if ($ce > 5) {
        return 'orange';
    }
    return 'lightblue';
}
```

---

## Тестовые случаи

```php
class DotExporterTest extends TestCase
{
    public function testExportsValidDot(): void
    {
        $graph = new DependencyGraph();
        $graph->addEdge('A', 'B');
        $graph->addEdge('B', 'C');

        $exporter = new DotExporter();
        $dot = $exporter->export($graph);

        $this->assertStringContainsString('digraph Dependencies', $dot);
        $this->assertStringContainsString('"A" -> "B"', $dot);
        $this->assertStringContainsString('"B" -> "C"', $dot);
    }

    public function testGroupsByNamespace(): void
    {
        $graph = new DependencyGraph();
        $graph->addNode('App\\Service\\UserService');
        $graph->addNode('App\\Repository\\UserRepository');

        $exporter = new DotExporter(new DotExporterOptions(groupByNamespace: true));
        $dot = $exporter->export($graph);

        $this->assertStringContainsString('subgraph cluster_', $dot);
        $this->assertStringContainsString('App\\Service', $dot);
        $this->assertStringContainsString('App\\Repository', $dot);
    }

    public function testUsesShortLabels(): void
    {
        $graph = new DependencyGraph();
        $graph->addNode('App\\Very\\Long\\Namespace\\UserService');

        $exporter = new DotExporter(new DotExporterOptions(shortLabels: true));
        $dot = $exporter->export($graph);

        $this->assertStringContainsString('label="UserService"', $dot);
    }

    public function testEscapesSpecialCharacters(): void
    {
        $graph = new DependencyGraph();
        $graph->addNode('App\\Class"With"Quotes');

        $exporter = new DotExporter();
        $dot = $exporter->export($graph);

        $this->assertStringContainsString('\\"', $dot);
    }

    public function testFiltersNamespaces(): void
    {
        $graph = new DependencyGraph();
        $graph->addNode('App\\Service\\Foo');
        $graph->addNode('App\\Tests\\FooTest');

        $exporter = new DotExporter(new DotExporterOptions(
            excludeNamespaces: ['App\\Tests']
        ));
        $dot = $exporter->export($graph);

        $this->assertStringContainsString('Foo', $dot);
        $this->assertStringNotContainsString('FooTest', $dot);
    }
}

class MermaidExporterTest extends TestCase
{
    public function testExportsValidMermaid(): void
    {
        $graph = new DependencyGraph();
        $graph->addEdge('A', 'B');

        $exporter = new MermaidExporter();
        $output = $exporter->export($graph);

        $this->assertStringContainsString('graph LR', $output);
        $this->assertStringContainsString('A --> B', $output);
    }

    public function testSanitizesBackslashes(): void
    {
        $graph = new DependencyGraph();
        $graph->addNode('App\\Foo');

        $exporter = new MermaidExporter();
        $output = $exporter->export($graph);

        $this->assertStringNotContainsString('\\', $output);
        $this->assertStringContainsString('App_Foo', $output);
    }
}
```

---

## Definition of Done

- [ ] `GraphExporter` interface создан
- [ ] `DotExporter` генерирует валидный DOT
- [ ] Grouping by namespace работает
- [ ] Short labels работают
- [ ] Color by instability работает
- [ ] Namespace filtering работает
- [ ] CLI command `graph:export` реализован
- [ ] Unit-тесты
- [ ] Integration-тест с Graphviz
- [ ] `composer check` проходит
- [ ] Документация с примерами

---

## Будущие улучшения

- [ ] MermaidExporter для GitHub/GitLab README
- [ ] SVG inline export (без Graphviz)
- [ ] Interactive HTML export (D3.js)
- [ ] Cycle highlighting
- [ ] Layer violation highlighting
- [ ] Package-level graph (aggregated)
