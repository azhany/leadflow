package metrics

import (
	"strings"
	"testing"
)

func TestRegistryRendersDeterministicPrometheusText(t *testing.T) {
	r := NewRegistry()
	r.Inc("leadflow_worker_events_total", map[string]string{"result": "ok"})
	r.Inc("leadflow_worker_events_total", map[string]string{"result": "retryable"})
	r.Add("leadflow_worker_event_duration_ms_total", nil, 25)

	out := r.Render()
	for _, want := range []string{
		"# TYPE leadflow_worker_events_total counter",
		`leadflow_worker_events_total{result="ok"} 1`,
		`leadflow_worker_events_total{result="retryable"} 1`,
		"leadflow_worker_event_duration_ms_total 25",
	} {
		if !strings.Contains(out, want) {
			t.Fatalf("missing %q in:\n%s", want, out)
		}
	}
}

func TestNilRegistryIsSafe(t *testing.T) {
	var r *Registry
	r.Inc("ignored", nil)
	if r.Render() != "" {
		t.Fatal("nil registry should render nothing")
	}
}
