FROM python:3.11-slim
RUN pip install --disable-pip-version-check --no-cache-dir --only-binary=:all: miniaudio==1.61 lameenc==1.8.1
RUN pip install --disable-pip-version-check --no-cache-dir numpy==2.2.6 onnxruntime==1.22.1 soundfile==0.13.1 regex==2025.11.3 num2words==0.5.14
COPY install_aligner.py /tmp/install_aligner.py
RUN python /tmp/install_aligner.py
ENV PYTHONPATH=/opt/cavaalign
WORKDIR /worker
COPY *.py ./
CMD ["python", "-u", "worker.py"]
