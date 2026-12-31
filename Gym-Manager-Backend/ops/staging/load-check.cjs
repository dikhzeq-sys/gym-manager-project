const { performance } = require('node:perf_hooks');

const target = new URL(process.argv[2] || 'https://localhost:18443/api/v1/clubs');
const concurrency = 50;
const rounds = 3;

async function measure() {
    const durations = [];
    for (let round = 0; round < rounds; round++) {
        const sample = await Promise.allSettled(Array.from({ length: concurrency }, async () => {
            const started = performance.now();
            const response = await fetch(target, {
                headers: { Accept: 'application/json' },
                signal: AbortSignal.timeout(10000),
            });
            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }
            const payload = await response.json();
            if (!Array.isArray(payload.data)) {
                throw new Error('Invalid catalogue response.');
            }
            return performance.now() - started;
        }));
        const failures = sample.filter((result) => result.status === 'rejected');
        if (failures.length) {
            throw new Error(`Round ${round + 1}: ${failures.length} failed requests. ${failures[0].reason}`);
        }
        durations.push(...sample.map((result) => result.value));
    }

    durations.sort((left, right) => left - right);
    const p95 = durations[Math.ceil(durations.length * 0.95) - 1];
    console.log(`${durations.length} requests, ${concurrency} concurrent, p95 ${p95.toFixed(1)} ms`);
    if (p95 > 2500) {
        process.exitCode = 1;
    }
}

measure().catch((error) => {
    console.error(error.message);
    process.exitCode = 1;
});
