import os
import base64
import io
from flask import Flask, request, jsonify, send_file
from diffusers import StableDiffusionImg2ImgPipeline
import torch
from PIL import Image

app = Flask(__name__)

MODEL_ID = "stabilityai/stable-diffusion-3-medium-diffusers"
pipe = None

def init_pipeline():
    global pipe
    if pipe is None:
        print("Loading Stable Diffusion model...")
        pipe = StableDiffusionImg2ImgPipeline.from_pretrained(
            MODEL_ID,
            torch_dtype=torch.float16 if torch.cuda.is_available() else torch.float32,
        )
        if torch.cuda.is_available():
            pipe = pipe.to("cuda")
        else:
            pipe = pipe.to("cpu")
        print("Model loaded successfully!")
    return pipe

@app.route('/generate', methods=['POST'])
def generate():
    try:
        data = request.json
        prompt = data.get('prompt', '')
        negative_prompt = data.get('negative_prompt', 'blurry, low quality, distorted, ugly, bad anatomy, watermark, text, signature, deformed')
        init_strength = data.get('init_strength', 0.5)
        num_inference_steps = data.get('num_inference_steps', 30)
        guidance_scale = data.get('guidance_scale', 7.5)
        
        image_data = data.get('image', '')
        if not image_data:
            return jsonify({'error': 'No image provided'}), 400
        
        image_bytes = base64.b64decode(image_data)
        input_image = Image.open(io.BytesIO(image_bytes)).convert('RGB')
        
        pipe = init_pipeline()
        
        result = pipe(
            prompt=prompt,
            image=input_image,
            negative_prompt=negative_prompt,
            strength=init_strength,
            num_inference_steps=num_inference_steps,
            guidance_scale=guidance_scale,
        ).images[0]
        
        output = io.BytesIO()
        result.save(output, format='PNG')
        output.seek(0)
        
        output_base64 = base64.b64encode(output.getvalue()).decode('utf-8')
        
        return jsonify({
            'image': f"data:image/png;base64,{output_base64}"
        })
        
    except Exception as e:
        return jsonify({'error': str(e)}), 500

@app.route('/health', methods=['GET'])
def health():
    return jsonify({'status': 'ok'})

if __name__ == '__main__':
    app.run(host='0.0.0.0', port=5000, debug=True)