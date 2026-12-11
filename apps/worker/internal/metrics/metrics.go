// Package metrics exposes in-process worker counters in Prometheus text
// format. It is deliberately dependency-free and never blocks the business
// path: rendering is a best-effort snapshot.
package metrics

import (
	"fmt"
	"sort"
	"strings"
	"sync"
)

type sampleKey struct {
	name   string
	labels string
}

type Registry struct {
	mu       sync.Mutex
	counters map[sampleKey]float64
}

func NewRegistry() *Registry {
	return &Registry{counters: map[sampleKey]float64{}}
}

func (r *Registry) Inc(name string, labels map[string]string) {
	r.Add(name, labels, 1)
}

func (r *Registry) Add(name string, labels map[string]string, value float64) {
	if r == nil {
		return
	}
	key := sampleKey{name: name, labels: renderLabels(labels)}
	r.mu.Lock()
	r.counters[key] += value
	r.mu.Unlock()
}

// Render returns Prometheus 0.0.4 text. Metric names are passed by callers
// from a fixed allowlist, never from user input.
func (r *Registry) Render() string {
	if r == nil {
		return ""
	}

	r.mu.Lock()
	snapshot := make(map[sampleKey]float64, len(r.counters))
	for k, v := range r.counters {
		snapshot[k] = v
	}
	r.mu.Unlock()

	keys := make([]sampleKey, 0, len(snapshot))
	for k := range snapshot {
		keys = append(keys, k)
	}
	sort.Slice(keys, func(i, j int) bool {
		if keys[i].name == keys[j].name {
			return keys[i].labels < keys[j].labels
		}
		return keys[i].name < keys[j].name
	})

	var b strings.Builder
	seenHelp := map[string]bool{}
	for _, k := range keys {
		if !seenHelp[k.name] {
			fmt.Fprintf(&b, "# TYPE %s counter\n", k.name)
			seenHelp[k.name] = true
		}
		if k.labels == "" {
			fmt.Fprintf(&b, "%s %g\n", k.name, snapshot[k])
		} else {
			fmt.Fprintf(&b, "%s{%s} %g\n", k.name, k.labels, snapshot[k])
		}
	}
	return b.String()
}

func renderLabels(labels map[string]string) string {
	if len(labels) == 0 {
		return ""
	}
	keys := make([]string, 0, len(labels))
	for k := range labels {
		keys = append(keys, k)
	}
	sort.Strings(keys)

	parts := make([]string, 0, len(keys))
	for _, k := range keys {
		parts = append(parts, fmt.Sprintf(`%s="%s"`, k, escape(labels[k])))
	}
	return strings.Join(parts, ",")
}

func escape(value string) string {
	return strings.NewReplacer(`\`, `\\`, `"`, `\"`, "\n", `\n`).Replace(value)
}
