<?php

namespace ClaudeAgentSDK\Tests\Unit\Transport;

use ClaudeAgentSDK\Messages\ResultMessage;
use ClaudeAgentSDK\Options\ClaudeAgentOptions;
use ClaudeAgentSDK\Transport\ProcessTransport;
use PHPUnit\Framework\TestCase;

/**
 * Regression for issue #9: output written just before the CLI exits must not be lost.
 */
class ProcessTransportFinalChunkTest extends TestCase
{
    private string $cli;

    protected function setUp(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            $this->markTestSkipped('Uses a POSIX shell script as a fake CLI.');
        }

        $this->cli = tempnam(sys_get_temp_dir(), 'fake-claude-');
        $result = json_encode([
            'type' => 'result',
            'subtype' => 'success',
            'is_error' => false,
            'result' => 'final answer',
            'session_id' => 's1',
        ]);
        // Many lines followed by the result written right before exit.
        file_put_contents($this->cli, "#!/bin/sh\nsleep 0.05\ni=0; while [ \$i -lt 200 ]; do echo 'noise line'; i=\$((i+1)); done\nprintf '%s\\n' '{$result}'\nexit 0\n");
        chmod($this->cli, 0755);
    }

    protected function tearDown(): void
    {
        if (isset($this->cli) && is_file($this->cli)) {
            unlink($this->cli);
        }
    }

    public function test_stream_yields_result_written_just_before_exit(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $transport = new ProcessTransport(['cli_path' => $this->cli]);
            $messages = iterator_to_array($transport->stream('hi', new ClaudeAgentOptions()), false);

            $results = array_values(array_filter($messages, fn ($m) => $m instanceof ResultMessage));
            $this->assertCount(1, $results, "Run {$i} lost the final result message");
            $this->assertSame('final answer', $results[0]->result);
        }
    }

    public function test_run_with_can_use_tool_keeps_result_written_just_before_exit(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $transport = new ProcessTransport(['cli_path' => $this->cli]);
            $options = (new ClaudeAgentOptions())->canUseTool(fn () => true);
            $messages = $transport->run('hi', $options);

            $results = array_values(array_filter($messages, fn ($m) => $m instanceof ResultMessage));
            $this->assertCount(1, $results, "Run {$i} lost the final result message");
            $this->assertSame('final answer', $results[0]->result);
        }
    }
}
