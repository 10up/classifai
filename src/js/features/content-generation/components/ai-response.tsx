/**
 * External dependencies
 */
import type { CSSProperties } from 'react';
import React from 'react';

/**
 * Props for the AIResponse component
 */
export interface AIResponseProps {
	content: string;
}

// Define style object outside of JSX
const contentStyles: CSSProperties = {
	padding: '10px 0px',
	color: '#333',
	wordBreak: 'break-word',
	whiteSpace: 'pre-line',
};

/**
 * AIResponse component
 *
 * Displays the AI's response in the chat UI. The completion is rendered
 * as plain text: it is model output influenced by prompts and source
 * content, so it must never be parsed as HTML.
 *
 * @param {AIResponseProps} props Component props
 * @return {React.ReactElement} AI response container
 */
export const AIResponse: React.FC< AIResponseProps > = ( { content } ) => {
	return <div style={ contentStyles }>{ content }</div>;
};
