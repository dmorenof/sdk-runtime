"""Medians of bench-cold.php lines (stdin), one row per tool: python3 bench-cold-summary.py < lines.jsonl"""
import json, statistics, sys

rows = [json.loads(line) for line in sys.stdin if line.strip()]
tools = list(dict.fromkeys(row['tool'] for row in rows))
print('| tool | runs | init (ms) | first call (ms) | second call (ms) | whole process (ms) | files at init | files on first call |')
print('|---|---:|---:|---:|---:|---:|---:|---:|')
for tool in tools:
    mine = [row for row in rows if row['tool'] == tool]
    median = lambda key: statistics.median(row[key] for row in mine)
    print(f"| {tool} | {len(mine)} | {median('init_ms'):.2f} | {median('first_ms'):.2f} | {median('second_ms'):.2f} | "
          f"{median('process_ms'):.2f} | {mine[0]['files_init']} | {mine[0]['files_first']} |")
