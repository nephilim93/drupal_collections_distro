# #!/usr/bin/env python3
# """
# Sample local LLM Query Script
#
# This script demonstrates how we call the local Ollama REST API (using GPU acceleration)
# to query a model and enforce a structured JSON schema response.
#
# Requirements:
#   - Ollama service running locally (e.g. `ollama serve`)
#   - Model pulled (e.g. `ollama pull qwen2.5-coder:7b`)
#   - Python `requests` library installed.
# """
#
# import requests
# import json
#
# def main():
#     # 1. Ollama Endpoint URL
#     # By default, Ollama listens on port 11434.
#     ollama_url = "http://localhost:11434/api/generate"
#
#     # 2. Configure the target model
#     model_name = "qwen2.5-coder:7b"
#
#     # 3. Define the JSON Schema to enforce structured output
#     # Ollama's API accepts a JSON Schema definition under the "format" parameter.
#     schema = {
#         "type": "object",
#         "properties": {
#             "vehicles": {
#                 "type": "array",
#                 "items": {
#                     "type": "object",
#                     "properties": {
#                         "brand": {"type": "string"},
#                         "model": {"type": "string"},
#                         "version": {"type": "string"},
#                         "description": {"type": "string"}
#                     },
#                     "required": ["brand", "model", "version", "description"]
#                 }
#             }
#         },
#         "required": ["vehicles"]
#     }
#
#     # 4. Formulate the prompt
#     prompt = """Act as a professional automotive database generator.
# Generate a comprehensive list of at least 30 popular vehicle models and their versions/trims produced between 2020 and 2026.
# """
#
#     # 5. Build the REST payload
#     payload = {
#         "model": model_name,
#         "prompt": prompt,
#         "format": schema,     # Enforces JSON output conforming to the schema
#         "stream": False,       # Disables streaming for a single complete response
#         "options": {
#             "temperature": 0.3 # Low temperature for more deterministic/factual output
#         }
#     }
#
#     # 6. Execute the POST request
#     try:
#         print(f"Sending request to Ollama ({model_name})...")
#         response = requests.post(ollama_url, json=payload, timeout=120)
#
#         if response.status_code == 200:
#             response_json = response.json()
#             raw_text = response_json.get("response", "").strip()
#             
#             # The response from Ollama matches our schema format
#             data = json.loads(raw_text)
#             print("Successfully received structured response:")
#             print(json.dumps(data, indent=2))
#         else:
#             print(f"Error calling Ollama API: Status {response.status_code}")
#
#     except Exception as e:
#         print(f"Error connecting to local Ollama API: {e}")
#
# if __name__ == "__main__":
#     main()
